<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AdminInspectorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Strong-Pass-2026!';

    /** @return array<string, string> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Amina Odhiambo',
            'email' => 'amina.inspector@kcaa.example',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    public function test_admin_can_view_inspector_list(): void
    {
        $admin = User::factory()->admin()->create();
        $inspector = User::factory()->inspector()->create(['name' => 'Daniel Kiprop']);
        User::factory()->applicant()->create(['name' => 'Not An Inspector']);

        $this->actingAs($admin)
            ->get('/admin/inspectors')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/inspectors')
                ->has('inspectors', 1)
                ->where('inspectors.0.email', $inspector->email)
                ->where('inspectors.0.name', 'Daniel Kiprop'));
    }

    public function test_admin_can_create_inspector_with_verified_email_and_audit_event(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/admin/inspectors', $this->payload(['role' => 'admin']))
            ->assertRedirect('/admin/inspectors')
            ->assertSessionHas('success');

        $created = User::where('email', 'amina.inspector@kcaa.example')->firstOrFail();
        $this->assertSame(Role::Inspector, $created->role);
        $this->assertNotNull($created->email_verified_at);

        $event = AuditEvent::where('action', 'inspector.created')->firstOrFail();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($created->id, (int) $event->subject_id);
        $this->assertNull(app(AuditLog::class)->verify());
    }

    public function test_new_inspector_can_log_in_and_view_queue(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/inspectors', $this->payload());
        auth()->logout();

        $this->post(route('login.store'), [
            'email' => 'amina.inspector@kcaa.example',
            'password' => self::PASSWORD,
        ]);
        $this->assertAuthenticated();

        $this->get('/queue')->assertOk();
    }

    public function test_inspector_cannot_access_inspector_management(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)->get('/admin/inspectors')->assertForbidden();
        $this->actingAs($inspector)->post('/admin/inspectors', $this->payload())->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'amina.inspector@kcaa.example']);
    }

    public function test_applicant_cannot_access_inspector_management(): void
    {
        $applicant = User::factory()->applicant()->create();

        $this->actingAs($applicant)->get('/admin/inspectors')->assertForbidden();
        $this->actingAs($applicant)->post('/admin/inspectors', $this->payload())->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'amina.inspector@kcaa.example']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/inspectors')->assertRedirect(route('login'));
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'amina.inspector@kcaa.example']);

        $this->actingAs($admin)
            ->post('/admin/inspectors', $this->payload())
            ->assertSessionHasErrors('email');

        $this->assertSame(1, User::where('email', 'amina.inspector@kcaa.example')->count());
        $this->assertSame(0, AuditEvent::where('action', 'inspector.created')->count());
    }

    public function test_invalid_email_and_mismatched_password_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post('/admin/inspectors', $this->payload([
                'email' => 'not-an-email',
                'password_confirmation' => 'something-else',
            ]))
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_self_registration_cannot_escalate_role(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $this->post(route('register.store'), [
            'name' => 'Sneaky Pilot',
            'email' => 'sneaky@example.org',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'role' => 'inspector',
        ]);

        $this->assertSame(Role::Applicant, User::where('email', 'sneaky@example.org')->firstOrFail()->role);
    }

    public function test_sidebar_flag_is_admin_only(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/queue')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.is_admin', true));

        $this->actingAs(User::factory()->inspector()->create())
            ->get('/queue')
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.is_admin', false));
    }
}
