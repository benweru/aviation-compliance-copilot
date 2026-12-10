<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Compliance\FieldExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class BadDateTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    public function test_a_relative_declared_date_is_treated_as_unreadable(): void
    {
        $inspector = User::factory()->inspector()->create();
        $declared = $this->validDeclared();
        $declared['date_of_birth'] = 'yesterday';
        $application = $this->submitApplication(
            declared: $declared,
            documents: $this->matchingDocuments($this->validDeclared()),
        );

        $application->update([
            'extraction' => [
                'medical_certificate' => [
                    'mode' => 'known_fields',
                    'confidence' => 0.95,
                    'fields' => [
                        'holder_name' => $declared['full_name'],
                        'date_of_birth' => $this->validDeclared()['date_of_birth'],
                        'medical_class' => 2,
                        'valid_until' => now()->addYear()->toDateString(),
                    ],
                ],
            ],
        ]);

        $this->actingAs($inspector)
            ->get(route('review.show', $application))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('review/show')
                ->where('fields', function ($fields) {
                    $row = $fields->firstWhere('label', 'Date of birth');

                    return $row !== null && $row['status'] === 'mismatch';
                }));
    }

    public function test_a_bad_date_of_birth_does_not_crash_the_review_page(): void
    {
        $inspector = User::factory()->inspector()->create();
        $declared = $this->validDeclared();
        $application = $this->submitApplication(
            declared: $declared,
            documents: $this->matchingDocuments($declared),
        );

        $application->update([
            'extraction' => [
                'medical_certificate' => [
                    'mode' => 'text_parser',
                    'confidence' => 0.6,
                    'fields' => [
                        'holder_name' => $declared['full_name'],
                        'date_of_birth' => 'not-a-date',
                        'medical_class' => 2,
                        'exam_date' => now()->subMonths(2)->toDateString(),
                        'valid_until' => now()->addYear()->toDateString(),
                    ],
                ],
            ],
        ]);

        $this->actingAs($inspector)
            ->get(route('review.show', $application))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('review/show')
                ->where('fields', function ($fields) {
                    $row = $fields->firstWhere('label', 'Date of birth');

                    return $row !== null && in_array($row['status'], ['missing', 'mismatch'], true);
                }));
    }

    public function test_known_fields_reject_a_non_numeric_total_hours(): void
    {
        $application = $this->submitApplication(documents: [
            'logbook' => [
                'holder_name' => 'Amina Wanjiru Kariuki',
                'total_hours' => 'many',
                'pic_hours' => 18,
                'solo_hours' => 12,
                'cross_country_hours' => 6,
            ],
        ]);

        $result = app(FieldExtractor::class)->extract($application->fresh(['documents']));

        $this->assertNull($result['logbook']['fields']['total_hours']);
        $this->assertNotSame('many', $result['logbook']['fields']['total_hours']);
        $this->assertEquals(18, $result['logbook']['fields']['pic_hours']);
    }
}
