<?php

namespace Tests\Feature;

use App\Events\InboxChanged;
use App\Jobs\DeliverEventPush;
use App\Models\Role;
use App\Models\User;
use App\Service\V1\EventPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Formularios\Models\Sector;
use Tests\TestCase;

class EventPublicationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $staff;

    private array $draft;

    private const URL = '/api/v1/admin/events';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.expo.enabled' => false, 'services.expo.token' => null]);
        Http::preventStrayRequests();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::ADMIN);
        $a = Sector::create(['name' => 'NORTE', 'active' => true]);
        $b = Sector::create(['name' => 'SUL', 'active' => true]);
        $this->manager = User::factory()->create(['sector_id' => $a->id]);
        $this->manager->managedSectors()->sync([$a->id, $b->id]);
        $this->staff = User::factory()->create(['sector_id' => $b->id]);
        $typeId = DB::table('event_types')->insertGetId(['name' => 'Relatório mensal', 'requires_month' => true]);
        $this->draft = ['title' => 'Relatório mensal', 'body' => 'Relatório disponível', 'event_type_id' => $typeId, 'month' => '2026-11', 'audience' => 'managers', 'target_ids' => [$a->id, $b->id], 'push' => false];
    }

    private function createDraft(): int
    {
        return $this->actingAs($this->admin)->postJson(self::URL, $this->draft)->assertCreated()->json('data.id');
    }

    public function test_only_admin_can_publish_and_month_is_required(): void
    {
        $this->actingAs($this->staff)->postJson(self::URL, $this->draft)->assertForbidden();
        $this->getJson(self::URL.'/meta')->assertForbidden();
        $this->actingAs($this->admin)->postJson(self::URL, [...$this->draft, 'month' => null])->assertUnprocessable();
        $this->postJson(self::URL, [...$this->draft, 'push' => true])->assertUnprocessable();
        $this->postJson(self::URL.'/types', ['name' => 'Treinamento', 'requires_month' => false])->assertCreated();
        $this->getJson(self::URL.'/meta')->assertOk()->assertJsonCount(3, 'data.types');
    }

    public function test_legacy_indicator_closing_type_cannot_be_selected_or_sent_by_id(): void
    {
        $typeId = DB::table('event_types')->where('name', 'Fechamento de indicadores')->firstOrFail()->id;
        $this->actingAs($this->admin);

        $types = $this->getJson(self::URL.'/meta')->assertOk()->json('data.types');
        $this->assertNotContains($typeId, array_column($types, 'id'));
        $this->postJson(self::URL, [...$this->draft, 'event_type_id' => $typeId])
            ->assertUnprocessable()->assertJsonValidationErrors('event_type_id');
        $this->assertDatabaseCount('hospital_events', 0);
    }

    public function test_disabled_types_block_existing_drafts_and_return_scheduled_events_to_draft(): void
    {
        $draft = $this->createDraft();
        $scheduled = $this->createDraft();
        $signature = $this->getJson(self::URL."/$draft/preview")->json('data.signature');
        $this->postJson(self::URL."/$scheduled/publish", [
            'signature' => $this->getJson(self::URL."/$scheduled/preview")->json('data.signature'),
            'scheduled_at' => now()->addHour()->toIso8601String(),
        ])->assertOk();

        DB::table('event_types')->where('id', $this->draft['event_type_id'])->update(['enabled' => false]);
        $this->getJson(self::URL."/$draft/preview")->assertConflict();
        $this->postJson(self::URL."/$draft/publish", compact('signature'))->assertUnprocessable()->assertJsonValidationErrors('event_type_id');
        $this->travel(2)->hours();
        app(EventPublisher::class)->publish($scheduled);

        $this->assertDatabaseHas('hospital_events', ['id' => $scheduled, 'status' => 'draft', 'scheduled_at' => null]);
        $this->assertDatabaseCount('event_recipients', 0);
    }

    public function test_user_has_one_sector_and_can_manage_multiple_others(): void
    {
        $payload = ['name' => 'Teste', 'username' => 'admin_test', 'password' => 'uma-senha-123', 'role' => Role::OPERATOR, 'modules' => ['formularios']];
        $this->actingAs($this->admin)->postJson('/api/v1/admin/users', $payload)->assertUnprocessable();
        $this->putJson('/api/v1/admin/users/'.$this->staff->id, ['sector_id' => $this->manager->sector_id, 'managed_sector_ids' => $this->draft['target_ids']])->assertOk()->assertJsonPath('data.sector_id', $this->manager->sector_id)->assertJsonCount(2, 'data.managed_sector_ids');
        $this->putJson('/api/v1/admin/users/'.$this->staff->id, ['managed_sector_ids' => []])->assertOk()->assertJsonCount(0, 'data.managed_sector_ids');
        $this->assertSame($this->manager->sector_id, $this->staff->fresh()->sector_id);
    }

    public function test_publishing_once_with_private_read_history(): void
    {
        $id = $this->createDraft();
        $url = self::URL.'/'.$id;
        $signature = $this->getJson($url.'/preview')->assertOk()->assertJsonCount(1, 'data.users')->json('data.signature');
        $this->postJson($url.'/publish', compact('signature'))->assertOk();
        $this->postJson($url.'/publish', compact('signature'))->assertConflict();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.recipients', 1);
        $inbox = '/api/v1/notifications';
        $notification = $this->actingAs($this->manager)->getJson($inbox)->assertOk()->assertJsonPath('unread', 1)->json('data.0.id');
        $this->actingAs($this->staff)->getJson($inbox)->assertJsonCount(0, 'data');
        $this->putJson($inbox.'/'.$notification.'/read')->assertNotFound();
        $this->actingAs($this->manager)->putJson($inbox.'/'.$notification.'/read')->assertOk()->assertJsonPath('unread', 0);
        $this->actingAs($this->admin)->getJson($url.'/history')->assertOk()->assertJsonPath('data.0.id', $this->manager->id);
        $this->getJson(self::URL)->assertJsonPath('data.0.reads', 1);
        $this->postJson($url.'/archive', ['version' => 2])->assertOk();
        $this->getJson(self::URL)->assertJsonPath('data.0.status', 'archived');
        $this->actingAs($this->manager)->getJson($inbox)->assertJsonCount(1, 'data');
    }

    public function test_publishing_and_reading_signal_open_devices(): void
    {
        Event::fake([InboxChanged::class]);
        $id = $this->createDraft();
        $url = self::URL.'/'.$id;
        $signature = $this->getJson($url.'/preview')->json('data.signature');
        $this->postJson($url.'/publish', compact('signature'))->assertOk();
        Event::assertDispatched(InboxChanged::class, fn (InboxChanged $event) => collect($event->broadcastOn())->pluck('name')->all() === ['private-inbox.'.$this->manager->id]);

        $notification = $this->actingAs($this->manager)->getJson('/api/v1/notifications')->json('data.0.id');
        $this->putJson('/api/v1/notifications/'.$notification.'/read')->assertOk();
        $this->putJson('/api/v1/notifications/'.$notification.'/read')->assertOk();
        Event::assertDispatchedTimes(InboxChanged::class, 2);
    }

    public function test_each_user_only_listens_to_own_inbox(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'key', 'broadcasting.connections.reverb.secret' => 'secret', 'broadcasting.connections.reverb.app_id' => 'app']);
        require base_path('routes/channels.php');
        $auth = '/api/broadcasting/auth';
        $this->postJson($auth, ['socket_id' => '1.1', 'channel_name' => 'private-inbox.'.$this->staff->id])->assertUnauthorized();
        $this->actingAs($this->staff)->postJson($auth, ['socket_id' => '1.1', 'channel_name' => 'private-inbox.'.$this->staff->id])->assertOk()->assertJsonStructure(['auth']);
        $this->postJson($auth, ['socket_id' => '1.1', 'channel_name' => 'private-inbox.'.$this->manager->id])->assertForbidden();
    }

    public function test_inbox_has_its_own_rate_limit(): void
    {
        $inbox = '/api/v1/notifications/unread';
        $this->actingAs($this->staff);
        RateLimiter::clear(md5('inbox'.'inbox|'.$this->staff->id));
        for ($i = 0; $i < 180; $i++) {
            RateLimiter::hit(md5('module-api'.'module|'.$this->staff->id));
        }
        $this->getJson($inbox)->assertOk();
        for ($i = 1; $i < 60; $i++) {
            $this->getJson($inbox)->assertOk();
        }
        $this->getJson($inbox)->assertTooManyRequests();
    }

    public function test_scheduling_uses_current_assignments_and_can_be_cancelled(): void
    {
        $this->draft['audience'] = 'staff';
        $this->draft['target_ids'] = [$this->staff->sector_id];
        $id = $this->createDraft();
        $url = self::URL.'/'.$id;
        $signature = $this->getJson($url.'/preview')->assertJsonPath('data.users.0.id', $this->staff->id)->json('data.signature');
        $this->postJson($url.'/publish', ['signature' => $signature, 'scheduled_at' => now()->addDay()->toIso8601String()])->assertOk();
        $this->assertDatabaseCount('event_recipients', 0);
        $this->postJson($url.'/cancel', ['version' => 2])->assertOk();
        $this->postJson($url.'/publish', compact('signature'))->assertConflict();
        $signature = $this->getJson($url.'/preview')->json('data.signature');
        $this->postJson($url.'/publish', ['signature' => $signature, 'scheduled_at' => now()->addDay()->toIso8601String()])->assertOk();
        $this->manager->update(['sector_id' => $this->staff->sector_id]);
        $this->travel(2)->days();
        app(EventPublisher::class)->publish($id);
        app(EventPublisher::class)->publish($id);
        $this->assertDatabaseCount('event_recipients', 2);
        $this->actingAs($this->manager)->putJson('/api/v1/notifications/read-all', ['through' => 99])->assertJsonPath('unread', 0);
        $this->actingAs($this->staff)->getJson('/api/v1/notifications/unread')->assertJsonPath('unread', 1);
    }

    public function test_preview_rejects_changed_recipients_and_preserves_published_snapshot(): void
    {
        $id = $this->createDraft();
        $url = self::URL.'/'.$id;
        $signature = $this->getJson($url.'/preview')->json('data.signature');
        $this->staff->managedSectors()->sync($this->draft['target_ids']);
        $this->postJson($url.'/publish', compact('signature'))->assertConflict();
        $changes = [...$this->draft, 'version' => 1, 'audience' => 'users', 'target_ids' => [$this->staff->id]];
        $this->putJson($url, $changes)->assertOk()->assertJsonPath('data.version', 2);
        $this->putJson($url, $changes)->assertConflict();
        $signature = $this->getJson($url.'/preview')->assertJsonCount(1, 'data.users')->json('data.signature');
        $this->postJson($url.'/publish', compact('signature'))->assertOk();
        $this->staff->managedSectors()->sync([]);
        $this->getJson($url.'/history')->assertJsonPath('data.0.id', $this->staff->id);
        $this->putJson($url, [...$changes, 'version' => 3])->assertConflict();
    }

    public function test_mobile_session_survives_web_login_and_rotates_on_same_installation(): void
    {
        $user = User::factory()->create(['username' => 'mobile.test', 'password' => 'local-password']);
        $credentials = ['username' => $user->username, 'password' => 'local-password'];
        $url = '/api/v1/auth/login';
        $first = $this->postJson($url, [...$credentials, 'client' => 'android'])->assertOk()->json('data');
        $this->postJson($url, $credentials)->assertOk();
        $this->postJson($url, [...$credentials, 'client' => 'android'])->assertOk();
        $this->assertSame(3, $user->tokens()->count());
        $this->postJson($url, [...$credentials, 'client' => 'android', 'installation' => $first['installation']])->assertOk();
        $this->assertSame(3, $user->tokens()->count());
        $this->assertNull(PersonalAccessToken::findToken($first['token']));
    }

    public function test_reassigned_devices_never_receive_pending_deliveries_but_expired_sessions_do(): void
    {
        config(['services.expo.enabled' => true, 'services.expo.token' => 'test-key']);
        Http::fake();
        $session = $this->manager->createToken('app', ['*'], now()->addHour())->plainTextToken;
        $another = $this->manager->createToken('app', ['*'], now()->addHour())->plainTextToken;
        $new = $this->staff->createToken('app', ['*'], now()->addHours(3))->plainTextToken;
        $path = '/api/v1/push-device';
        $this->withToken($session)->putJson($path, ['token' => 'ExpoPushToken[shared]'])->assertOk();
        auth()->forgetGuards();
        $this->withToken($another)->putJson($path, ['token' => 'ExpoPushToken[second]'])->assertOk();
        $this->draft['push'] = true;
        $id = $this->createDraft();
        $url = self::URL.'/'.$id;
        $this->postJson($url.'/publish', ['signature' => $this->getJson($url.'/preview')->json('data.signature')])->assertOk();
        $this->assertDatabaseCount('notification_deliveries', 2);
        auth()->forgetGuards();
        $this->withToken($new)->putJson($path, ['token' => 'ExpoPushToken[shared]'])->assertOk();
        auth()->forgetGuards();
        $this->withToken($session)->putJson($path, ['token' => 'ExpoPushToken[shared]'])->assertConflict();
        $this->travel(65)->minutes();
        foreach (DB::table('notification_deliveries')->pluck('id') as $delivery) {
            (new DeliverEventPush($delivery))->handle();
        }
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request[0]['to'] === 'ExpoPushToken[second]');
        $this->assertSame(1, DB::table('notification_deliveries')->where('status', 'failed')->count());
    }

    public function test_device_survives_session_rotation_and_expires_by_inactivity(): void
    {
        config(['services.expo.enabled' => true, 'services.expo.token' => 'test-key']);
        Http::fake(['*/push/send' => Http::response(['data' => [['status' => 'ok', 'id' => 'ticket']]])]);
        $this->manager->update(['username' => 'device.test', 'password' => 'local-password']);
        $credentials = ['username' => 'device.test', 'password' => 'local-password', 'client' => 'android'];
        $first = $this->postJson('/api/v1/auth/login', $credentials)->assertOk()->json('data');
        $this->withToken($first['token'])->putJson('/api/v1/push-device', ['token' => 'ExpoPushToken[phone]'])->assertOk();
        auth()->forgetGuards();
        $second = $this->postJson('/api/v1/auth/login', [...$credentials, 'installation' => $first['installation']])->assertOk()->json('data.token');
        $this->assertDatabaseHas('push_devices', ['user_id' => $this->manager->id, 'access_token_id' => null]);
        $this->withToken($second)->putJson('/api/v1/push-device', ['token' => 'ExpoPushToken[phone]'])->assertOk();
        $this->assertDatabaseCount('push_devices', 1);
        $this->assertDatabaseHas('push_devices', ['access_token_id' => PersonalAccessToken::findToken($second)->id]);

        $this->travel(13)->hours();
        $this->draft['push'] = true;
        $id = $this->createDraft();
        app(EventPublisher::class)->publish($id, $this->admin, $this->getJson(self::URL.'/'.$id.'/preview')->json('data.signature'));
        (new DeliverEventPush(DB::table('notification_deliveries')->value('id')))->handle();
        Http::assertSent(fn ($request) => $request[0]['to'] === 'ExpoPushToken[phone]');

        $this->travel(EventPublisher::DEVICE_DAYS + 1)->days();
        $id = $this->createDraft();
        app(EventPublisher::class)->publish($id, $this->admin, $this->getJson(self::URL.'/'.$id.'/preview')->json('data.signature'));
        $this->assertDatabaseCount('notification_deliveries', 1);
    }

    public function test_push_is_generic_and_logout_unlinks_the_device(): void
    {
        config(['services.expo.enabled' => true, 'services.expo.token' => 'test-key']);
        Http::fake(['*/push/send' => Http::response(['data' => [['status' => 'ok', 'id' => 'ticket']]]), '*/push/getReceipts' => Http::response(['data' => ['ticket' => ['status' => 'ok']]])]);
        $token = $this->manager->createToken('app', ['*'], now()->addHours(2))->plainTextToken;
        $this->withToken($token)->putJson('/api/v1/push-device', ['token' => 'ExpoPushToken[test]'])->assertOk();
        $this->draft['push'] = true;
        $id = $this->createDraft();
        app(EventPublisher::class)->publish($id, $this->admin, $this->getJson(self::URL.'/'.$id.'/preview')->json('data.signature'));
        $job = new DeliverEventPush(DB::table('notification_deliveries')->value('id'));
        $job->handle();
        $job->handle();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request[0]['title'] === 'SIGHosp' && $request[0]['body'] === 'Há um aviso novo. Toque para ler.' && ! str_contains($request->body(), $this->draft['title']) && $request[0]['to'] === 'ExpoPushToken[test]');
        $this->travel(16)->minutes();
        $job->handle();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'accepted']);
        auth()->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();
        $this->assertDatabaseCount('push_devices', 0);
    }

    public function test_indicator_publication_events_send_real_text_in_push(): void
    {
        config(['services.expo.enabled' => true, 'services.expo.token' => 'test-key']);
        Http::fake(['*/push/send' => Http::response(['data' => [['status' => 'ok', 'id' => 'ticket']]])]);
        $token = $this->manager->createToken('app', ['*'], now()->addHours(2))->plainTextToken;
        $this->withToken($token)->putJson('/api/v1/push-device', ['token' => 'ExpoPushToken[indicators]'])->assertOk();

        foreach (['dashboards.indicators_ready', 'dashboards.indicators_corrected'] as $revision => $code) {
            app(EventPublisher::class)->automatic(
                code: $code,
                source: '1:2026-11:'.($revision + 1),
                actor: $this->admin,
                userIds: collect([$this->manager->id]),
                variables: [
                    '{dashboard}' => 'Indicadores NSP',
                    '{competencia}' => '11/2026',
                    '{revisao}' => (string) ($revision + 1),
                ],
                action: ['screen' => 'dashboard', 'dashboard_id' => 1, 'month' => '2026-11', 'revision' => $revision + 1],
                month: '2026-11',
            );
        }

        $deliveries = DB::table('notification_deliveries')->orderBy('id')->pluck('id');
        $this->assertCount(2, $deliveries);
        foreach ($deliveries as $deliveryId) {
            (new DeliverEventPush($deliveryId))->handle();
        }

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request[0]['title'] === 'Indicadores NSP já estão no ar'
            && $request[0]['body'] === 'A competência 11/2026 já pode ser conferida. Toque para abrir o painel.');
        Http::assertSent(fn ($request) => $request[0]['title'] === 'Indicadores NSP foram atualizados'
            && $request[0]['body'] === 'A competência 11/2026 ganhou a revisão 2. Toque para ver o que mudou.');
    }
}
