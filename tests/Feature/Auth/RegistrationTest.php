<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        config([
            'services.google.client_id' => 'google-id',
            'services.google.client_secret' => 'google-secret',
        ]);

        $this->get(route('register'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/register')
                ->where('oauthProviders.google', true)
                ->where('oauthProviders.github', false));
    }

    public function test_new_users_can_register(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $response = $this->post(route('register.store'), [
            'name' => 'New Pilot',
            'email' => 'newpilot@example.org',
            'password' => 'Password-12345!',
            'password_confirmation' => 'Password-12345!',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'newpilot@example.org')->first();
        $this->assertNotNull($user);
        $this->assertSame('New Pilot', $user->name);
        $this->assertSame(Role::Applicant, $user->role);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        User::factory()->create(['email' => 'taken@example.org']);

        $this->post(route('register.store'), [
            'name' => 'Another',
            'email' => 'taken@example.org',
            'password' => 'Password-12345!',
            'password_confirmation' => 'Password-12345!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_registration_rejects_invalid_email(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $this->post(route('register.store'), [
            'name' => 'Bad Email',
            'email' => 'not-an-email',
            'password' => 'Password-12345!',
            'password_confirmation' => 'Password-12345!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_registration_is_throttled_after_five_attempts_per_minute(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $payload = [
            'name' => 'Throttled',
            'email' => 'not-an-email',
            'password' => 'Password-12345!',
            'password_confirmation' => 'Password-12345!',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('register.store'), $payload)
                ->assertSessionHasErrors('email');
        }

        $this->post(route('register.store'), $payload)->assertStatus(429);
    }
}
