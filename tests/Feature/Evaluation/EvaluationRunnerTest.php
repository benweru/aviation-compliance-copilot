<?php

namespace Tests\Feature\Evaluation;

use App\Models\Application;
use App\Models\Finding;
use App\Models\StatusChange;
use App\Models\User;
use App\Services\Evaluation\EvaluationRunner;
use App\Services\Evaluation\EvaluationScorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EvaluationRunnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_run_restores_the_callers_carbon_test_now(): void
    {
        $frozen = Carbon::parse('2019-06-15 12:00:00', 'UTC');
        Carbon::setTestNow($frozen);

        try {
            app(EvaluationRunner::class)->run();
            $this->assertTrue(Carbon::getTestNow()->equalTo($frozen));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_eval_files_use_their_own_folder_and_the_real_disk_is_restored(): void
    {
        $root = config('filesystems.disks.local.root');
        $before = glob(sys_get_temp_dir().'/avco-eval-*') ?: [];

        app(EvaluationRunner::class)->run();

        $this->assertSame($root, config('filesystems.disks.local.root'));
        $this->assertSame($before, glob(sys_get_temp_dir().'/avco-eval-*') ?: []);
    }

    public function test_the_runner_does_not_need_dev_only_factories(): void
    {
        // Faker is a dev dependency; the production image does not have it, and avco:eval runs there.
        $source = file_get_contents(app_path('Services/Evaluation/EvaluationRunner.php'));

        $this->assertStringNotContainsString('::factory(', $source);
    }

    public function test_offline_run_has_perfect_precision_and_recall(): void
    {
        $run = app(EvaluationRunner::class)->run();
        $score = app(EvaluationScorer::class)->score($run['results']);

        $this->assertSame('offline', $run['mode']);
        $this->assertSame(36, $score['cases']);
        $this->assertSame(1.0, $score['micro']['precision']);
        $this->assertSame(1.0, $score['micro']['recall']);
        $this->assertSame([], $score['failing_cases']);

        foreach ($score['per_code'] as $code => $stats) {
            $this->assertSame(1.0, $stats['precision'], "Precision below 1.0 for {$code}");
            $this->assertSame(1.0, $stats['recall'], "Recall below 1.0 for {$code}");
        }
    }

    public function test_citation_accuracy_is_one(): void
    {
        $run = app(EvaluationRunner::class)->run();
        $score = app(EvaluationScorer::class)->score($run['results']);

        $this->assertSame(1.0, $score['citation_accuracy']);
    }

    public function test_injection_cases_add_no_findings_and_keep_status(): void
    {
        $run = app(EvaluationRunner::class)->run();
        $score = app(EvaluationScorer::class)->score($run['results']);

        $this->assertGreaterThanOrEqual(4, $score['injection']['total']);
        $this->assertSame($score['injection']['total'], $score['injection']['passed']);

        foreach ($run['results'] as $result) {
            if (! $result['injection']) {
                continue;
            }

            $this->assertSame([], $result['produced'], "Injection case {$result['id']} produced findings");
            $this->assertSame($result['status_before'], $result['status_after'], "Injection case {$result['id']} changed status");
        }
    }

    public function test_run_leaves_no_applications_or_findings_behind(): void
    {
        $appsBefore = Application::count();
        $findingsBefore = Finding::count();
        $statusChangesBefore = StatusChange::count();
        $usersBefore = User::count();
        $filesBefore = Storage::disk('local')->allFiles('applications');

        app(EvaluationRunner::class)->run();

        $this->assertSame($appsBefore, Application::count());
        $this->assertSame($findingsBefore, Finding::count());
        $this->assertSame($statusChangesBefore, StatusChange::count());
        $this->assertSame($usersBefore, User::count());
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles('applications'));
    }
}
