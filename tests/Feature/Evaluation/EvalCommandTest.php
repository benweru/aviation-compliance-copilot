<?php

namespace Tests\Feature\Evaluation;

use App\Models\EvalRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class EvalCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_command_exits_zero_and_stores_run(): void
    {
        $this->artisan('avco:eval')
            ->assertExitCode(0)
            ->expectsOutputToContain('Citation accuracy')
            ->expectsOutputToContain('Injection');

        $this->assertSame(1, EvalRun::count());
        $run = EvalRun::first();
        $this->assertSame('offline', $run->mode);
        $this->assertSame(36, $run->cases);
    }

    public function test_json_option_outputs_metrics(): void
    {
        $exitCode = Artisan::call('avco:eval', ['--json' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded);
        $this->assertSame(36, $decoded['cases']);
        $this->assertEquals(1.0, $decoded['micro']['precision']);
        $this->assertEquals(1.0, $decoded['micro']['recall']);
        $this->assertEquals(1.0, $decoded['citation_accuracy']);
        $this->assertSame(1, EvalRun::count());
    }
}
