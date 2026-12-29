<?php

namespace Tests\Feature\Dashboards;

use App\Events\InboxChanged;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Dashboards\Models\Dashboard;
use Modules\Dashboards\Policies\DashboardPolicy;
use Modules\Formularios\Models\Sector;
use Tests\TestCase;

class DashboardPeriodTest extends TestCase
{
    use RefreshDatabase;

    private function user(bool $admin = false): User
    {
        $user = User::factory()->create();
        $user->modules()->create(['module' => 'dashboards']);
        if ($admin) {
            $user->assignRole(Role::ADMIN);
        }

        return $user;
    }

    public function test_sector_management_and_panel_access_do_not_grant_publication_rights(): void
    {
        $dashboard = Dashboard::create(['name' => 'NSP', 'active' => true]);
        $manager = $this->user();
        $manager->managedSectors()->attach(Sector::create(['name' => 'Norte', 'active' => true]));
        $dashboard->users()->attach($manager);
        $path = "/api/v1/dashboards/{$dashboard->id}";
        $url = $path.'/periods/2026-11/publish';

        $this->postJson($url)->assertUnauthorized();
        $this->assertFalse((new DashboardPolicy)->publishIndicators($manager, $dashboard));
        $this->actingAs($manager)->getJson($path)->assertOk()->assertJsonPath('data.can_publish_indicators', false);
        $this->postJson($url)->assertForbidden();
        $this->putJson($path.'/notification-audience', ['user_ids' => null])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole(Role::ADMIN);
        $this->actingAs($admin)->postJson($url)->assertForbidden();
        $dashboard->update(['active' => false]);
        $this->actingAs($this->user(true))->postJson($url)->assertForbidden();
        $this->assertDatabaseCount('dashboard_periods', 0);
        $this->assertDatabaseCount('hospital_events', 0);
    }

    public function test_publication_notifies_only_authorized_users_once_and_reopening_allows_one_correction(): void
    {
        $dashboard = Dashboard::create(['name' => 'Indicadores NSP', 'active' => true]);
        $admin = $this->user(true);
        $reader = $this->user();
        $noModule = User::factory()->create();
        $dashboard->users()->attach([$reader->id, $noModule->id]);
        $noPanel = $this->user();
        $url = "/api/v1/dashboards/{$dashboard->id}/periods/2026-11";
        Event::fake([InboxChanged::class]);

        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('data.status', 'open');
        $this->postJson($url.'/review')->assertOk()->assertJsonPath('data.status', 'review');
        $this->assertDatabaseCount('hospital_events', 0);
        $this->postJson($url.'/publish')->assertOk()->assertJsonPath('data.revision', 1);
        $this->postJson($url.'/publish')->assertConflict();
        $this->assertDatabaseCount('event_recipients', 2);
        $this->assertDatabaseMissing('event_recipients', ['user_id' => $noPanel->id]);
        $this->assertDatabaseMissing('event_recipients', ['user_id' => $noModule->id]);
        Event::assertDispatchedTimes(InboxChanged::class, 1);
        $this->actingAs($reader)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.code', 'dashboards.indicators_ready')
            ->assertJsonPath('data.0.action.dashboard_id', $dashboard->id)
            ->assertJsonPath('data.0.action.month', '2026-11')
            ->assertJsonPath('data.0.title', 'Indicadores NSP já estão no ar')
            ->assertJsonPath('data.0.body', 'A competência 11/2026 já pode ser conferida. Toque para abrir o painel.');
        $this->actingAs($admin)->postJson($url.'/reopen', ['revision' => 1])->assertOk();
        $this->postJson($url.'/publish')->assertConflict();
        $this->postJson($url.'/publish', ['revision' => 1])->assertOk()->assertJsonPath('data.revision', 2);
        $this->assertDatabaseHas('hospital_events', [
            'source_key' => "dashboards.indicators_corrected:{$dashboard->id}:2026-11:2",
            'title' => 'Indicadores NSP foram atualizados',
            'body' => 'A competência 11/2026 ganhou a revisão 2. Toque para ver o que mudou.',
        ]);
        $this->assertDatabaseCount('hospital_events', 2);
    }

    public function test_selected_recipients_are_checked_again_when_publishing(): void
    {
        $dashboard = Dashboard::create(['name' => 'NSP', 'active' => true]);
        $reader = $this->user();
        $removed = $this->user();
        $dashboard->users()->attach([$reader->id, $removed->id]);
        $url = "/api/v1/dashboards/{$dashboard->id}";
        $audience = $url.'/notification-audience';

        $this->actingAs($this->user(true))->getJson($audience)->assertOk()->assertJsonCount(3, 'data.eligible_users');
        $this->putJson($audience, ['user_ids' => [$this->user()->id]])->assertUnprocessable();
        $this->putJson($audience, ['user_ids' => [$reader->id, $removed->id]])->assertOk();
        $preview = $this->getJson($url.'/periods/2026-11?preview=1')->assertOk()
            ->assertJsonCount(2, 'data.preview.recipients')->json('data.preview');
        $dashboard->users()->detach($removed);
        $this->postJson($url.'/periods/2026-11/publish', ['signature' => $preview['signature']])->assertConflict();
        $this->assertDatabaseCount('dashboard_periods', 0);
        $this->assertDatabaseCount('event_recipients', 0);
        $this->postJson($url.'/periods/2026-13/publish')->assertUnprocessable();
        $signature = $this->getJson($url.'/periods/2026-11?preview=1')->assertOk()
            ->assertJsonPath('data.preview.recipients.0.id', $reader->id)->json('data.preview.signature');
        $this->postJson($url.'/periods/2026-11/publish', compact('signature'))->assertOk();

        $this->assertDatabaseCount('event_recipients', 1);
        $this->assertDatabaseHas('event_recipients', ['user_id' => $reader->id]);
    }

    public function test_preview_shows_when_publication_will_not_notify_anyone(): void
    {
        $dashboard = Dashboard::create(['name' => 'NSP', 'active' => true]);
        $url = "/api/v1/dashboards/{$dashboard->id}/periods/2026-11";
        DB::table('event_types')->where('code', 'dashboards.indicators_ready')->update(['enabled' => false]);

        $signature = $this->actingAs($this->user(true))->getJson($url.'?preview=1')->assertOk()
            ->assertJsonPath('data.preview.notifications_enabled', false)
            ->assertJsonCount(0, 'data.preview.recipients')->json('data.preview.signature');
        $this->postJson($url.'/publish', compact('signature'))->assertOk()->assertJsonPath('data.status', 'published');

        $this->assertDatabaseCount('event_recipients', 0);
    }

    public function test_rolling_back_publication_discards_inbox_and_broadcast(): void
    {
        $dashboard = Dashboard::create(['name' => 'NSP', 'active' => true]);
        $this->actingAs($this->user(true));
        Event::fake([InboxChanged::class]);

        DB::beginTransaction();
        $this->postJson("/api/v1/dashboards/{$dashboard->id}/periods/2026-11/publish")->assertOk();
        $this->assertDatabaseCount('event_recipients', 1);
        DB::rollBack();

        $this->assertDatabaseCount('event_recipients', 0);
        $this->assertDatabaseCount('dashboard_periods', 0);
        Event::assertNotDispatched(InboxChanged::class);
    }
}
