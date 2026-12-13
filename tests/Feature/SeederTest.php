<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_the_demo_users_and_checked_applications(): void
    {
        Storage::fake('local');

        $this->seed();

        $this->assertSame(10, User::count());
        $this->assertSame(8, Application::count());
        $this->assertSame(8, Application::whereNotNull('checked_at')->count());
    }

    public function test_each_demo_pilot_owns_only_their_own_application(): void
    {
        Storage::fake('local');

        $this->seed();
        // Re-running the seed must not duplicate accounts or applications.
        $this->seed();

        $this->assertSame(10, User::count());
        $this->assertSame(8, Application::count());

        $brian = User::where('email', 'applicant@avco.test')->firstOrFail();

        $this->actingAs($brian)
            ->get(route('applications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('applications.data', 1)
                ->where('applications.data.0.applicant', 'Brian Otieno Omondi'));

        foreach (range(2, 8) as $n) {
            $pilot = User::where('email', "applicant{$n}@avco.test")->firstOrFail();
            $this->assertSame(1, Application::where('applicant_id', $pilot->id)->count(), $pilot->email);
            $this->assertSame($pilot->name, Application::where('applicant_id', $pilot->id)->firstOrFail()->declaredName());
        }
    }
}
