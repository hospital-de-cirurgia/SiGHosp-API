<?php

namespace Tests\Feature;

use App\Jobs\DeliverEventPush;
use App\Models\Role;
use App\Models\User;
use App\Service\V1\EventPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $this->draft = ['title' => 'Fechamento', 'body' => 'Indicadores disponíveis', 'event_type_id' => 1, 'month' => '2026-11', 'audience' => 'managers', 'target_ids' => [$a->id, $b->id], 'push' => false];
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

    public function test_reassigned_or_expired_devices_never_receive_pending_deliveries(): void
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
        Http::assertNothingSent();
        $this->assertSame(2, DB::table('notification_deliveries')->where('status', 'failed')->count());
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
        Http::assertSent(fn ($request) => ! str_contains($request->body(), 'Fechamento') && $request[0]['to'] === 'ExpoPushToken[test]');
        $this->travel(16)->minutes();
        $job->handle();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'accepted']);
        auth()->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();
        $this->assertDatabaseCount('push_devices', 0);
    }
}
