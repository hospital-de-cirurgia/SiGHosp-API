<?php

namespace Tests\Feature;

use App\Events\AppReleasePublished;
use App\Jobs\DeliverEventPush;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AutomaticCommunicationTest extends TestCase
{
    use RefreshDatabase;

    private const RELEASES = '/api/v1/admin/app-releases';

    private const CHECK = '/api/v1/app/release?platform=android&version_code=';

    private const SETTINGS = '/api/v1/comunicacao/automations';

    private const RELEASE = [
        'platform' => 'android',
        'version' => '1.4.0',
        'version_code' => 24,
        'min_version_code' => 21,
        'download_url' => 'https://example.com/app.apk',
        'release_notes' => ['Novos painéis'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app_release.android.latest_version_code' => 12, 'app_release.android.min_version_code' => 9,
            'services.expo.enabled' => false]);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::ADMIN);

        return $user;
    }

    public function test_only_admin_can_manage_versions_and_automations(): void
    {
        $user = User::factory()->create();
        $user->modules()->create(['module' => 'comunicacao']);

        $this->postJson(self::RELEASES, self::RELEASE)->assertUnauthorized();
        $this->actingAs($user)->postJson(self::RELEASES, self::RELEASE)->assertForbidden();
        $this->getJson(self::SETTINGS)->assertForbidden();
        $this->actingAs($this->admin())->postJson(self::RELEASES, [...self::RELEASE, 'min_version_code' => 25, 'download_url' => 'http://example.com/app.apk'])
            ->assertUnprocessable()->assertJsonValidationErrors(['min_version_code', 'download_url']);
        $this->assertDatabaseCount('app_releases', 0);
    }

    public function test_public_check_uses_only_published_versions_and_rolls_back_on_withdrawal(): void
    {
        $admin = $this->admin();
        $this->getJson(self::CHECK.'abc')->assertUnprocessable();
        $id = $this->actingAs($admin)->postJson(self::RELEASES, self::RELEASE)->assertCreated()->json('data.id');
        $url = self::RELEASES.'/'.$id;
        $this->getJson(self::CHECK.'12')->assertOk()->assertJsonPath('data.latest_version_code', 12);
        $this->putJson($url, [...self::RELEASE, 'message' => 'Nova versão'])->assertOk();
        $this->postJson($url.'/publish')->assertOk()->assertJsonPath('data.published_by', $admin->id);
        $this->postJson($url.'/publish')->assertConflict();
        $this->putJson($url, self::RELEASE)->assertConflict();
        $this->getJson(self::CHECK.'20')->assertOk()->assertJsonPath('data.update_required', true)
            ->assertJsonPath('data.latest_version', '1.4.0')->assertJsonPath('data.url', self::RELEASE['download_url'])
            ->assertJsonPath('data.release_notes.0', 'Novos painéis');
        $this->getJson(self::CHECK.'21')->assertOk()->assertJsonPath('data.update_available', true)->assertJsonPath('data.update_required', false);
        $this->getJson(self::CHECK.'24')->assertOk()->assertJsonPath('data.update_available', false);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.0.action.screen', 'app_update');
        $next = $this->postJson(self::RELEASES, [...self::RELEASE, 'version_code' => 25])->assertCreated()->json('data.id');
        $this->postJson(self::RELEASES.'/'.$next.'/publish', ['notify' => false])->assertOk();
        $this->getJson(self::CHECK.'24')->assertJsonPath('data.latest_version_code', 25);
        $this->assertDatabaseCount('hospital_events', 1);
        $this->postJson(self::RELEASES.'/'.$next.'/withdraw')->assertOk();
        $this->getJson(self::CHECK.'24')->assertJsonPath('data.latest_version_code', 24);
        $this->postJson($url.'/withdraw')->assertOk();
        $this->getJson(self::CHECK.'24')->assertJsonPath('data.latest_version_code', 12);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('unread', 0);
    }

    public function test_communication_grant_allows_manual_announcements_but_cannot_impersonate_automatic_events(): void
    {
        $user = User::factory()->create();
        $url = '/api/v1/comunicacao/events';
        $draft = ['event_type_id' => 2, 'title' => 'Aviso', 'body' => 'Teste', 'audience' => 'all', 'target_ids' => [], 'push' => false];

        $this->actingAs($user)->postJson($url, $draft)->assertForbidden();
        $user->modules()->create(['module' => 'comunicacao']);
        $this->postJson('/api/v1/admin/events', $draft)->assertForbidden();
        $automaticId = DB::table('event_types')->where('code', 'system.update_available')->value('id');
        $this->postJson($url, [...$draft, 'event_type_id' => $automaticId])->assertUnprocessable();
        $id = $this->postJson($url, $draft)->assertCreated()->json('data.id');
        $signature = $this->getJson("$url/$id/preview")->assertOk()->json('data.signature');
        $this->postJson("$url/$id/publish", compact('signature'))->assertOk();
        $this->assertDatabaseHas('event_recipients', ['event_id' => $id, 'user_id' => $user->id]);
    }

    public function test_custom_templates_are_validated_and_replayed_events_do_not_duplicate_notifications(): void
    {
        $admin = $this->admin();
        $url = self::SETTINGS.'/system.update_available';
        $settings = ['enabled' => true, 'push' => false, 'title_template' => 'Versão {versao}', 'body_template' => 'Novidades'];

        $this->actingAs($admin)->getJson(self::SETTINGS)->assertOk()->assertJsonCount(3, 'data');
        $this->putJson($url, [...$settings, 'title_template' => '{dashboard}'])->assertUnprocessable();
        $this->putJson($url, $settings)->assertOk();
        $id = $this->postJson(self::RELEASES, self::RELEASE)->assertCreated()->json('data.id');
        $this->postJson(self::RELEASES.'/'.$id.'/publish')->assertOk();
        AppReleasePublished::dispatch($admin, 'android', '1.4.0', 24, true);

        $this->assertDatabaseCount('hospital_events', 1);
        $operator = User::factory()->create();
        $operator->modules()->create(['module' => 'comunicacao']);
        $eventId = DB::table('hospital_events')->value('id');
        $this->actingAs($operator)->getJson('/api/v1/comunicacao/events')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/comunicacao/events/$eventId/history")->assertForbidden();
        $this->getJson("/api/v1/comunicacao/events/$eventId/deliveries")->assertForbidden();
        $this->actingAs($admin);
        $this->assertDatabaseHas('hospital_events', ['title' => 'Versão 1.4.0', 'source_key' => 'system.update_available:android:24']);
        $this->putJson($url, [...$settings, 'enabled' => false])->assertOk();
        $next = $this->postJson(self::RELEASES, [...self::RELEASE, 'version_code' => 25])->assertCreated()->json('data.id');
        $this->postJson(self::RELEASES.'/'.$next.'/publish')->assertOk();
        $this->getJson(self::CHECK.'24')->assertJsonPath('data.update_available', true);
        $this->assertDatabaseCount('hospital_events', 1);
    }

    public function test_upgrading_before_the_push_job_runs_suppresses_the_delivery(): void
    {
        config(['services.expo.enabled' => true, 'services.expo.token' => 'test']);
        $user = User::factory()->create();
        $token = $user->createToken('app')->plainTextToken;
        $device = ['token' => 'ExpoPushToken[phone]', 'platform' => 'android', 'version_code' => 21];
        $this->withToken($token)->putJson('/api/v1/push-device', $device)->assertOk();
        auth()->forgetGuards();
        $id = $this->actingAs($this->admin())->postJson(self::RELEASES, self::RELEASE)->assertCreated()->json('data.id');
        $this->postJson(self::RELEASES.'/'.$id.'/publish')->assertOk();
        auth()->forgetGuards();
        $this->withToken($token)->putJson('/api/v1/push-device', [...$device, 'version_code' => 24])->assertOk();

        (new DeliverEventPush(DB::table('notification_deliveries')->value('id')))->handle();

        $this->assertDatabaseHas('notification_deliveries', ['status' => 'cancelled']);
        Http::assertNothingSent();
    }

    public function test_update_push_only_targets_outdated_android_devices_and_cancels_on_withdrawal(): void
    {
        config(['services.expo.enabled' => true, 'services.expo.token' => 'test']);
        $user = User::factory()->create();
        foreach ([['android', 21], ['android', 24], ['ios', 10]] as $index => [$platform, $version]) {
            $this->withToken($user->createToken('app')->plainTextToken)->putJson('/api/v1/push-device', [
                'token' => "ExpoPushToken[phone$index]", 'platform' => $platform, 'version_code' => $version,
            ])->assertOk();
            auth()->forgetGuards();
        }
        $id = $this->actingAs($this->admin())->postJson(self::RELEASES, self::RELEASE)->assertCreated()->json('data.id');
        $this->postJson(self::RELEASES.'/'.$id.'/publish')->assertOk();

        $this->assertDatabaseCount('notification_deliveries', 1);
        $delivery = DB::table('notification_deliveries')->first();
        $this->assertDatabaseHas('push_devices', ['id' => $delivery->device_id, 'version_code' => 21]);
        $eventId = DB::table('hospital_events')->value('id');
        $this->getJson("/api/v1/comunicacao/events/$eventId/deliveries?status=pending")
            ->assertOk()->assertJsonPath('data.0.user_id', $user->id)->assertJsonMissingPath('data.0.token');
        $this->postJson(self::RELEASES.'/'.$id.'/withdraw')->assertOk();
        (new DeliverEventPush($delivery->id))->handle();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'cancelled']);
        Http::assertNothingSent();
    }
}
