<?php

namespace Tests\Unit;

use App\Http\Presenters\ReviewPresenter;
use App\Models\Application;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReviewPresenterClassTest extends TestCase
{
    private function rows(int $declaredClass, int $extractedClass, string $declaredId = '38920411'): array
    {
        $application = new Application;
        $application->forceFill([
            'declared' => ['full_name' => 'Brian Otieno Omondi', 'medical_class' => $declaredClass, 'national_id' => $declaredId],
            'extraction' => [
                'medical_certificate' => ['mode' => 'ai', 'confidence' => 1.0, 'fields' => ['holder_name' => 'BRIAN OTIENO OMONDI', 'medical_class' => $extractedClass, 'valid_until' => '2028-01-01']],
                'identity_document' => ['mode' => 'ai', 'confidence' => 1.0, 'fields' => ['full_name' => 'BRIAN OTIENO OMONDI', 'id_number' => '38920411']],
            ],
            'submitted_at' => Carbon::parse('2026-12-12'),
        ]);

        return collect(ReviewPresenter::fields($application))->keyBy('label')->all();
    }

    public function test_declared_class_that_differs_from_certificate_is_a_mismatch(): void
    {
        $row = $this->rows(1, 2)['Medical class'];

        $this->assertSame('mismatch', $row['status']);
        $this->assertSame('Does not match the form', $row['note']);
    }

    public function test_matching_class_two_is_a_match(): void
    {
        $this->assertSame('match', $this->rows(2, 2)['Medical class']['status']);
    }

    public function test_national_id_mismatch_has_a_note(): void
    {
        $row = $this->rows(2, 2, '12345678')['National ID'];

        $this->assertSame('mismatch', $row['status']);
        $this->assertSame('Does not match the form', $row['note']);
    }
}
