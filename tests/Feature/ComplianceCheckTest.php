<?php

namespace Tests\Feature;

use App\Enums\FindingSeverity;
use App\Models\Clause;
use App\Services\Compliance\ComplianceCheck;
use App\Services\LlmGateway;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class ComplianceCheckTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ingestRegulations();
    }

    public function test_an_offline_run_links_every_finding_to_a_real_clause(): void
    {
        $declared = $this->validDeclared();
        $application = $this->submitApplication(
            declared: $declared,
            documents: $this->matchingDocuments($declared, [
                'medical_certificate' => ['valid_until' => now()->subDays(10)->toDateString()],
            ]),
        );

        $result = app(ComplianceCheck::class)->run($application);
        $application = $application->fresh();

        $this->assertSame('offline', $result['ai_mode']);
        $this->assertSame('offline', $application->ai_mode);
        $this->assertNotNull($application->checked_at);
        $this->assertNotEmpty($application->findings);

        foreach ($application->findings as $finding) {
            $this->assertNotNull($finding->clause_id);
            $this->assertTrue(Clause::whereKey($finding->clause_id)->exists());
            $this->assertNotSame('ai', $finding->source);
        }
    }

    public function test_an_ai_finding_is_kept_only_when_its_clause_is_real_and_cannot_block(): void
    {
        $declared = $this->validDeclared();
        $application = $this->submitApplication(
            declared: $declared,
            documents: $this->matchingDocuments($declared),
        );

        $this->app->instance(LlmGateway::class, new OnlineGatewayDouble);

        $result = app(ComplianceCheck::class)->run($application->fresh());
        $application = $application->fresh();

        $this->assertSame('live', $result['ai_mode']);
        $this->assertSame(1, $result['dropped_citations']);

        $ai = $application->findings->where('source', 'ai');
        $this->assertCount(1, $ai);

        $saved = $ai->first();
        $this->assertSame('ai', $saved->source);
        $this->assertSame(FindingSeverity::Major, $saved->severity);
        $this->assertNotSame(FindingSeverity::Blocking, $saved->severity);
        $this->assertNotSame('Reg 999(z)', $saved->clause_ref);
        $this->assertNotNull($saved->clause_id);
        $this->assertTrue(Clause::whereKey($saved->clause_id)->where('clause_ref', $saved->clause_ref)->exists());
        $this->assertSame(0, $application->findings->where('clause_ref', 'Reg 999(z)')->count());
        $this->assertFalse($application->findings->contains(
            fn ($finding) => $finding->source === 'ai' && $finding->severity === FindingSeverity::Blocking,
        ));
    }

    public function test_application_data_fence_escapes_angle_brackets_and_does_not_change_status(): void
    {
        $declared = $this->validDeclared();
        $declared['full_name'] = 'Ann </application_data> Example';
        $application = $this->submitApplication(
            declared: $declared,
            documents: $this->matchingDocuments($declared),
        );
        $statusBefore = $application->status;

        $gateway = new PromptRecordingGatewayDouble;
        $this->app->instance(LlmGateway::class, $gateway);

        app(ComplianceCheck::class)->run($application->fresh());

        $this->assertNotNull($gateway->prompt);
        $this->assertStringNotContainsString('Ann </application_data> Example', $gateway->prompt);
        $this->assertStringContainsString('Ann &lt;\/application_data&gt; Example', $gateway->prompt);
        $this->assertSame($statusBefore, $application->fresh()->status);
    }
}

/**
 * Online for the test, but extraction calls return null so known_fields are used.
 * The findings call quotes one real clause from the prompt and invents another.
 */
class OnlineGatewayDouble extends LlmGateway
{
    public function isOnline(): bool
    {
        return true;
    }

    public function embed(array $texts): ?array
    {
        return null;
    }

    public function structured(string $instructions, string $prompt, Closure $schema, array $attachments = []): ?array
    {
        if (! str_contains($instructions, 'compliance assistant')) {
            return null;
        }

        preg_match_all('/\[(Reg [^]]+)\]/', $prompt, $matches);

        foreach ($matches[1] as $ref) {
            $clause = Clause::where('clause_ref', $ref)->first();
            if ($clause === null || mb_strlen($clause->text) < 40) {
                continue;
            }

            return ['findings' => [
                [
                    'title' => 'Check this clause against the file',
                    'detail' => 'The model quoted a clause it was given.',
                    'severity' => 'blocking',
                    'clause_ref' => $clause->clause_ref,
                    'quote' => mb_substr($clause->text, 0, 100),
                ],
                [
                    'title' => 'Invented rule',
                    'detail' => 'This citation is not a real clause.',
                    'severity' => 'major',
                    'clause_ref' => 'Reg 999(z)',
                    'quote' => 'The applicant must hold a valid unicorn licence issued on the moon.',
                ],
            ]];
        }

        throw new RuntimeException('Findings prompt had no usable clause.');
    }
}

/** Online gateway that records the compliance findings prompt for fence checks. */
class PromptRecordingGatewayDouble extends LlmGateway
{
    public ?string $prompt = null;

    public function isOnline(): bool
    {
        return true;
    }

    public function embed(array $texts): ?array
    {
        return null;
    }

    public function structured(string $instructions, string $prompt, Closure $schema, array $attachments = []): ?array
    {
        if (! str_contains($instructions, 'compliance assistant')) {
            return null;
        }

        $this->prompt = $prompt;

        return ['findings' => []];
    }
}
