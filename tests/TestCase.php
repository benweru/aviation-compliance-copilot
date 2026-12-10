<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /** Parse the real regulations PDF into clauses, without calling the AI. */
    protected function ingestRegulations(): void
    {
        $this->artisan('avco:ingest-regulations', ['--no-embed' => true])->assertSuccessful();
    }
}
