<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesApplications;
use Tests\TestCase;

class PreventBackHistoryTest extends TestCase
{
    use CreatesApplications, RefreshDatabase;

    public function test_authenticated_dashboard_and_applications_responses_are_not_stored_in_cache(): void
    {
        $applicant = User::factory()->applicant()->create();
        $this->submitApplication($applicant);

        foreach ([route('dashboard'), route('applications.index')] as $url) {
            $response = $this->actingAs($applicant)->get($url);
            $this->assertContains($response->getStatusCode(), [200, 302]);
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertSame('no-cache', $response->headers->get('Pragma'));
        }
    }
}
