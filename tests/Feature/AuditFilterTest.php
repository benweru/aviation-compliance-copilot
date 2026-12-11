<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuditFilterTest extends TestCase
{
    use RefreshDatabase;

    private function seedEvents(): User
    {
        $audit = app(AuditLog::class);
        $alice = User::factory()->create(['name' => 'Alice Actor']);
        $bob = User::factory()->create(['name' => 'Bob Actor']);

        Carbon::setTestNow('2026-01-10 12:00:00');
        $audit->record('alpha.action', $alice, $alice, ['reference' => 'PEL-2026-00001']);

        Carbon::setTestNow('2026-01-15 12:00:00');
        $audit->record('beta.action', $bob, $bob, ['reference' => 'PEL-2026-00002']);

        Carbon::setTestNow('2026-02-01 12:00:00');
        $audit->record('alpha.action', $alice, $alice, ['reference' => 'PEL-2026-00003']);

        Carbon::setTestNow();

        return $alice;
    }

    public function test_reference_filter(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedEvents();

        $this->actingAs($inspector)
            ->get(route('audit.index', ['reference' => 'PEL-2026-00002']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('events.data', 1)
                ->where('events.data.0.action', 'beta.action'));
    }

    public function test_action_filter(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedEvents();

        $this->actingAs($inspector)
            ->get(route('audit.index', ['action' => 'alpha.action']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 2));
    }

    public function test_actor_filter(): void
    {
        $inspector = User::factory()->inspector()->create();
        $alice = $this->seedEvents();

        $this->actingAs($inspector)
            ->get(route('audit.index', ['actor_id' => $alice->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 2));
    }

    public function test_date_range_filter(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedEvents();

        $this->actingAs($inspector)
            ->get(route('audit.index', ['from' => '2026-01-12', 'to' => '2026-01-31']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 1));
    }

    public function test_combined_filters(): void
    {
        $inspector = User::factory()->inspector()->create();
        $alice = $this->seedEvents();

        $this->actingAs($inspector)
            ->get(route('audit.index', [
                'action' => 'alpha.action',
                'actor_id' => $alice->id,
                'from' => '2026-02-01',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('events.data', 1)
                ->where('events.data.0.reference', 'PEL-2026-00003'));
    }

    public function test_pagination_uses_page_size_twenty_five(): void
    {
        $inspector = User::factory()->inspector()->create();
        $audit = app(AuditLog::class);
        $actor = User::factory()->create();

        for ($i = 1; $i <= 30; $i++) {
            $audit->record('bulk.test', $actor, $actor, ['reference' => "PEL-2026-{$i}"]);
        }

        $this->actingAs($inspector)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('events.data', 25)
                ->where('events.total', 30)
                ->where('events.prev_page_url', null)
                ->where('events.next_page_url', fn ($url) => str_contains($url ?? '', 'page=2')));

        $this->actingAs($inspector)
            ->get(route('audit.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('events.data', 5));
    }

    public function test_applicant_still_cannot_view_audit(): void
    {
        User::factory()->applicant()->create();

        $this->actingAs(User::factory()->applicant()->create())
            ->get(route('audit.index'))
            ->assertForbidden();
    }

    public function test_filter_options_include_actions_and_actors(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedEvents();

        $this->actingAs($inspector)
            ->get(route('audit.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('filterOptions.actions', 2)
                ->has('filterOptions.actors', 2));
    }
}
