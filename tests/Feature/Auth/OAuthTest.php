<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\OauthAccount;
use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class OAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    private function configureProvider(string $provider): void
    {
        config([
            "services.{$provider}.client_id" => 'test-client-id',
            "services.{$provider}.client_secret" => 'test-client-secret',
        ]);
    }

    /** @param  array{id: string, name?: string, email?: string|null, avatar?: string|null, email_verified?: bool}  $attributes */
    private function mockSocialiteUser(string $provider, array $attributes): void
    {
        $user = Mockery::mock(SocialiteUser::class);
        $user->shouldReceive('getId')->andReturn($attributes['id']);
        $user->shouldReceive('getName')->andReturn($attributes['name'] ?? 'OAuth User');
        $user->shouldReceive('getEmail')->andReturn($attributes['email'] ?? 'oauth@example.com');
        $user->shouldReceive('getAvatar')->andReturn($attributes['avatar'] ?? 'https://example.com/avatar.png');
        $user->user = ['email_verified' => $attributes['email_verified'] ?? true];

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->andReturn($user);

        Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
    }

    public function test_google_redirect_sends_user_to_provider(): void
    {
        $this->configureProvider('google');

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(redirect('https://example.test/oauth'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get(route('oauth.redirect', ['provider' => 'google']))
            ->assertRedirect('https://example.test/oauth');
    }

    public function test_github_redirect_sends_user_to_provider(): void
    {
        $this->configureProvider('github');

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')->andReturn(redirect('https://example.test/oauth'));
        Socialite::shouldReceive('driver')->with('github')->andReturn($driver);

        $this->get(route('oauth.redirect', ['provider' => 'github']))
            ->assertRedirect('https://example.test/oauth');
    }

    public function test_unknown_provider_returns_not_found(): void
    {
        $this->get('/auth/twitter/redirect')->assertNotFound();
        $this->get('/auth/twitter/callback')->assertNotFound();
    }

    public function test_unconfigured_provider_returns_not_found(): void
    {
        config([
            'services.google.client_id' => null,
            'services.google.client_secret' => null,
        ]);

        $this->get(route('oauth.redirect', ['provider' => 'google']))->assertNotFound();
        $this->get(route('oauth.callback', ['provider' => 'google']))->assertNotFound();
    }

    public function test_google_creates_applicant_and_oauth_account(): void
    {
        $this->configureProvider('google');
        $this->mockSocialiteUser('google', [
            'id' => 'google-1',
            'name' => 'Grace OAuth',
            'email' => 'grace.oauth@example.com',
        ]);

        $response = $this->get(route('oauth.callback', ['provider' => 'google']));

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'grace.oauth@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(Role::Applicant, $user->role);
        $this->assertNotNull($user->email_verified_at);

        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-1',
            'email' => 'grace.oauth@example.com',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'action' => 'auth.oauth_login',
            'actor_id' => $user->id,
            'subject_id' => $user->id,
        ]);

        $event = AuditEvent::query()->where('action', 'auth.oauth_login')->first();
        $this->assertNotNull($event);
        $this->assertSame('google', $event->payload['provider']);
        $this->assertSame('1', $event->payload['new_user']);
        $this->assertSame('0', $event->payload['linked']);
        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_github_creates_applicant_and_oauth_account(): void
    {
        $this->configureProvider('github');
        $this->mockSocialiteUser('github', [
            'id' => 'github-9',
            'name' => 'Faith OAuth',
            'email' => 'faith.oauth@example.com',
        ]);

        $this->get(route('oauth.callback', ['provider' => 'github']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $user = User::query()->where('email', 'faith.oauth@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame(Role::Applicant, $user->role);

        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_user_id' => 'github-9',
        ]);
    }

    public function test_existing_email_links_oauth_account_without_duplicate_user(): void
    {
        $existing = User::factory()->create(['email' => 'link.me@example.com']);

        $this->configureProvider('google');
        $this->mockSocialiteUser('google', [
            'id' => 'google-link-1',
            'email' => 'link.me@example.com',
        ]);

        $this->get(route('oauth.callback', ['provider' => 'google']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, User::query()->where('email', 'link.me@example.com')->count());
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $existing->id,
            'provider' => 'google',
            'provider_user_id' => 'google-link-1',
        ]);

        $event = AuditEvent::query()->where('action', 'auth.oauth_login')->first();
        $this->assertSame('0', $event->payload['new_user']);
        $this->assertSame('1', $event->payload['linked']);
    }

    public function test_existing_oauth_account_logs_user_in(): void
    {
        $user = User::factory()->create();
        OauthAccount::query()->create([
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_user_id' => 'gh-existing',
            'email' => $user->email,
        ]);

        $this->configureProvider('github');
        $this->mockSocialiteUser('github', [
            'id' => 'gh-existing',
            'email' => $user->email,
        ]);

        $this->get(route('oauth.callback', ['provider' => 'github']))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_google_email_is_rejected_and_does_not_link(): void
    {
        $existing = User::factory()->create(['email' => 'victim@example.com']);

        $this->configureProvider('google');
        $this->mockSocialiteUser('google', [
            'id' => 'google-evil-1',
            'email' => 'victim@example.com',
            'email_verified' => false,
        ]);

        $this->get(route('oauth.callback', ['provider' => 'google']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertDatabaseCount('oauth_accounts', 0);
        $this->assertSame(0, $existing->oauthAccounts()->count());
    }

    public function test_provider_failure_redirects_to_login_with_error(): void
    {
        $this->configureProvider('google');

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->andThrow(new \Exception('denied'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get(route('oauth.callback', ['provider' => 'google']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Sign-in with Google was cancelled or failed. Try again.');

        $this->assertGuest();
    }

    public function test_oauth_error_query_redirects_to_login_with_error(): void
    {
        $this->configureProvider('github');

        $this->get(route('oauth.callback', ['provider' => 'github', 'error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Sign-in with GitHub was cancelled or failed. Try again.');

        $this->assertGuest();
    }

    public function test_users_with_two_factor_enabled_are_not_logged_in_via_oauth(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->withTwoFactor()->create(['email' => '2fa@example.com']);

        $this->configureProvider('google');
        $this->mockSocialiteUser('google', [
            'id' => 'google-2fa',
            'email' => '2fa@example.com',
        ]);

        $this->get(route('oauth.callback', ['provider' => 'google']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
        $this->assertSame(0, OauthAccount::query()->count());
    }

    public function test_login_page_exposes_oauth_provider_flags(): void
    {
        config([
            'services.google.client_id' => 'google-id',
            'services.google.client_secret' => 'google-secret',
            'services.github.client_id' => null,
            'services.github.client_secret' => null,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('oauthProviders.google', true)
                ->where('oauthProviders.github', false));
    }
}
