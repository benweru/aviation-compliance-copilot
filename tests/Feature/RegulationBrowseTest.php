<?php

namespace Tests\Feature;

use App\Models\Clause;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegulationBrowseTest extends TestCase
{
    use RefreshDatabase;

    private function seedClauses(): void
    {
        Clause::query()->insert([
            [
                'source' => 'test',
                'regulation_number' => 41,
                'clause_ref' => 'Reg 41(a)',
                'part' => 'Part I',
                'heading' => 'Age',
                'text' => 'Age text',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'source' => 'test',
                'regulation_number' => 41,
                'clause_ref' => 'Reg 41(e)',
                'part' => 'Part I',
                'heading' => 'Medical',
                'text' => 'Medical text',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'source' => 'test',
                'regulation_number' => 61,
                'clause_ref' => 'Reg 61(1)',
                'part' => 'Part II',
                'heading' => 'Training',
                'text' => 'Training text',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function test_part_filter_limits_browse_results(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedClauses();

        $this->actingAs($inspector)
            ->get(route('regulations.index', ['part' => 'Part II']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('clauses.data', 1)
                ->where('clauses.data.0.clause_ref', 'Reg 61(1)')
                ->where('part', 'Part II'));
    }

    public function test_jump_filter_matches_regulation_prefix(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedClauses();

        $this->actingAs($inspector)
            ->get(route('regulations.index', ['jump' => '41']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('clauses.data', 2)
                ->where('jump', '41'));

        $this->actingAs($inspector)
            ->get(route('regulations.index', ['jump' => 'Reg 61']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('clauses.data', 1));
    }

    public function test_parts_list_includes_counts(): void
    {
        $inspector = User::factory()->inspector()->create();
        $this->seedClauses();

        $this->actingAs($inspector)
            ->get(route('regulations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('parts', 2)
                ->where('parts.0.part', 'Part I')
                ->where('parts.0.count', 2));
    }
}
