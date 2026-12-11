<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\OauthAccount;
use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class OAuthController extends Controller
{
    /** @var list<string> */
    private const ALLOWED_PROVIDERS = ['google', 'github'];

    public function redirect(string $provider): RedirectResponse|SymfonyRedirectResponse
    {
        if (! $this->providerIsReady($provider)) {
            abort(404);
        }

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider, AuditLog $auditLog): RedirectResponse
    {
        if (! $this->providerIsReady($provider)) {
            abort(404);
        }

        $label = $this->providerLabel($provider);

        if ($request->query('error')) {
            return $this->failedLoginRedirect($label);
        }

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Throwable) {
            return $this->failedLoginRedirect($label);
        }

        if (! $socialUser instanceof SocialiteUser) {
            return $this->failedLoginRedirect($label);
        }

        $email = $socialUser->getEmail();
        $providerUserId = (string) $socialUser->getId();

        if ($email === null || $email === '') {
            return redirect()
                ->route('login')
                ->with('error', "Sign-in with {$label} could not continue without an email from the provider.");
        }

        // Never trust an email the provider has not verified: it would allow account takeover.
        if (! $this->emailIsVerified($provider, $socialUser)) {
            return redirect()
                ->route('login')
                ->with('error', "Your {$label} email is not verified, so we cannot sign you in with it.");
        }

        $oauthAccount = OauthAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        $newUser = false;
        $linked = false;
        $user = $oauthAccount?->user ?? User::query()->where('email', $email)->first();

        if ($user?->hasEnabledTwoFactorAuthentication()) {
            return redirect()
                ->route('login')
                ->with('error', 'This account uses two-factor authentication. Sign in with your password and 2FA code.');
        }

        try {
            $user = DB::transaction(function () use (
                $oauthAccount,
                $user,
                $email,
                $provider,
                $providerUserId,
                $socialUser,
                &$newUser,
                &$linked,
            ): User {
                if ($oauthAccount) {
                    $oauthAccount->update([
                        'email' => $socialUser->getEmail(),
                        'avatar_url' => $socialUser->getAvatar(),
                    ]);

                    return $oauthAccount->user()->firstOrFail();
                }

                if ($user) {
                    OauthAccount::create([
                        'user_id' => $user->id,
                        'provider' => $provider,
                        'provider_user_id' => $providerUserId,
                        'email' => $email,
                        'avatar_url' => $socialUser->getAvatar(),
                    ]);
                    $linked = true;

                    return $user;
                }

                $user = User::create([
                    'name' => $socialUser->getName() ?: Str::before($email, '@'),
                    'email' => $email,
                    'password' => Str::random(40),
                    'role' => Role::Applicant,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();

                OauthAccount::create([
                    'user_id' => $user->id,
                    'provider' => $provider,
                    'provider_user_id' => $providerUserId,
                    'email' => $email,
                    'avatar_url' => $socialUser->getAvatar(),
                ]);

                $newUser = true;

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // A parallel callback created the same user/link first: ask the person to retry.
            return $this->failedLoginRedirect($label);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $auditLog->record('auth.oauth_login', $user, $user, [
            'provider' => $provider,
            'new_user' => $newUser ? '1' : '0',
            'linked' => $linked ? '1' : '0',
        ]);

        return redirect()->intended(route('dashboard'));
    }

    private function providerIsReady(string $provider): bool
    {
        if (! in_array($provider, self::ALLOWED_PROVIDERS, true)) {
            return false;
        }

        $config = config("services.{$provider}");

        return filled($config['client_id'] ?? null) && filled($config['client_secret'] ?? null);
    }

    /** Google reports `email_verified`; Socialite's GitHub driver only returns the primary verified email. */
    private function emailIsVerified(string $provider, SocialiteUser $socialUser): bool
    {
        if ($provider === 'github') {
            return true;
        }

        return filter_var($socialUser->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    private function providerLabel(string $provider): string
    {
        return match ($provider) {
            'google' => 'Google',
            'github' => 'GitHub',
            default => ucfirst($provider),
        };
    }

    private function failedLoginRedirect(string $label): RedirectResponse
    {
        return redirect()
            ->route('login')
            ->with('error', "Sign-in with {$label} was cancelled or failed. Try again.");
    }
}
