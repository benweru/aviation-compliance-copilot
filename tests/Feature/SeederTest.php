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

        $this->assertSame(4, User::count());
        $this->assertSame(8, Application::count());
        $this->assertSame(8, Application::whereNotNull('checked_at')->count());
    }
}
