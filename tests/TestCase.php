<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Inertia pages render @vite(); tests must not depend on a prior `npm run build`
        // (CI and fresh clones have no public/build/manifest.json).
        $this->withoutVite();
    }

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
