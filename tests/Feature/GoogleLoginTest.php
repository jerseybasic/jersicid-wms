<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\User;
use App\Services\GoogleLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Masuk dengan Google, model persetujuan Owner:
 * akun lama cocok lewat email, pendaftar baru menunggu disetujui, email harus terverifikasi.
 */
class GoogleLoginTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => 'https://wms.test/auth/google/callback',
        ]);
    }

    private function fakeGoogle(string $email, string $id = 'google-123', bool $verified = true, string $name = 'Budi Santoso'): void
    {
        $user = (new SocialiteUser)->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verified, 'name' => $name])
            ->map(['id' => $id, 'email' => $email, 'name' => $name]);

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    private function googleCallback()
    {
        return $this->get(route('auth.google.callback', ['code' => 'abc', 'state' => 'xyz']));
    }

    public function test_button_hidden_and_routes_safe_when_not_configured(): void
    {
        config(['services.google.client_id' => null, 'services.google.client_secret' => null]);

        $this->assertFalse(GoogleLogin::enabled());
        $this->get(route('login'))->assertOk()->assertDontSee('Masuk dengan Google')->assertSee('Minta ke Owner');
        $this->get(route('auth.google'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_button_shows_and_redirects_to_google_when_configured(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Masuk dengan Google');

        $response = $this->get(route('auth.google'));
        $response->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth', $response->headers->get('Location'));
        $this->assertStringContainsString('client_id=test-client-id', $response->headers->get('Location'));
        $this->assertStringContainsString('prompt=select_account', $response->headers->get('Location'));
    }

    public function test_existing_account_logs_in_by_same_email_and_password_still_works(): void
    {
        $owner = User::factory()->role('OWNER')->create(['email' => 'owner@jersic.id', 'password' => 'password-lama-123']);
        $this->fakeGoogle('Owner@Jersic.id');

        $this->googleCallback()->assertRedirect(route('dashboard.owner'));
        $this->assertAuthenticatedAs($owner);
        $this->assertSame('google-123', $owner->fresh()->google_id);
        $this->assertTrue(AuditTrail::where('action', 'LOGIN_GOOGLE')->where('user_id', $owner->id)->exists());

        // Password lama tetap bisa dipakai
        $this->post(route('logout'));
        // Password lama tetap diterima (lalu diminta kode verifikasi email)
        $this->post(route('login'), ['email' => 'owner@jersic.id', 'password' => 'password-lama-123'])
            ->assertRedirect(route('login.verify'));
    }

    public function test_new_google_user_waits_for_approval_and_cannot_log_in(): void
    {
        $this->fakeGoogle('baru@gmail.com', 'google-new', true, 'Budi S. 🙂');

        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHas('success');
        $this->assertGuest();

        $user = User::where('email', 'baru@gmail.com')->firstOrFail();
        $this->assertSame('MENUNGGU', $user->status);
        $this->assertSame('google-new', $user->google_id);
        $this->assertSame('Budi S', $user->name);
        $this->assertTrue(AuditTrail::where('action', 'REGISTER_GOOGLE')->where('user_id', $user->id)->exists());

        // Coba lagi sebelum disetujui: tetap ditolak, tidak membuat akun kedua
        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(1, User::where('email', 'baru@gmail.com')->count());
    }

    public function test_unverified_google_email_is_refused(): void
    {
        $owner = User::factory()->role('OWNER')->create(['email' => 'owner@jersic.id']);
        $this->fakeGoogle('owner@jersic.id', 'google-x', false);

        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull($owner->fresh()->google_id);
        $this->assertSame(1, User::count());
        $this->assertTrue(AuditTrail::where('action', 'LOGIN_GOOGLE_FAILED')->exists());
    }

    public function test_inactive_deleted_and_differently_linked_accounts_are_refused(): void
    {
        User::factory()->create(['email' => 'nonaktif@jersic.id', 'status' => 'NONAKTIF']);
        $this->fakeGoogle('nonaktif@jersic.id');
        $this->googleCallback()->assertSessionHasErrors('email');
        $this->assertGuest();

        User::factory()->create(['email' => 'hapus@jersic.id'])->delete();
        $this->fakeGoogle('hapus@jersic.id', 'google-h');
        $this->googleCallback()->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, User::where('email', 'hapus@jersic.id')->count());

        $linked = User::factory()->create(['email' => 'tertaut@jersic.id']);
        $linked->forceFill(['google_id' => 'google-asli'])->save();
        $this->fakeGoogle('tertaut@jersic.id', 'google-lain');
        $this->googleCallback()->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cancel_and_provider_error_go_back_to_login(): void
    {
        $this->get(route('auth.google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andThrow(new \Laravel\Socialite\Two\InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->googleCallback()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_owner_approves_with_role_then_user_can_log_in(): void
    {
        $owner = $this->userWithRole('OWNER');
        $pending = User::factory()->create(['email' => 'baru@gmail.com', 'name' => 'Budi', 'status' => 'MENUNGGU']);
        $pending->forceFill(['google_id' => 'google-new'])->save();

        // Belum disetujui: tidak tampil di Kelola User, tampil di Persetujuan Akun dan lonceng
        $this->actingAs($owner)->get(route('users.index'))->assertOk()
            ->assertDontSee('baru@gmail.com')->assertSee('1 pendaftar lewat Google menunggu persetujuan');
        $this->get(route('account-approvals.index'))->assertOk()->assertSee('baru@gmail.com')
            ->assertSee('Pendaftar Google menunggu persetujuan');

        $this->patch(route('account-approvals.approve', $pending->id), ['role' => 'ADMIN_GUDANG', 'workspace_default' => 'GUDANG'])
            ->assertSessionHasNoErrors();
        $pending->refresh();
        $this->assertSame('AKTIF', $pending->status);
        $this->assertSame('ADMIN_GUDANG', $pending->role);

        $log = AuditTrail::where('action', 'APPROVE_ACCOUNT')->firstOrFail();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame(['status' => 'MENUNGGU'], $log->old_values);
        $this->assertSame('ADMIN_GUDANG', $log->new_values['role']);

        $this->post(route('logout'));
        $this->fakeGoogle('baru@gmail.com', 'google-new');
        $this->googleCallback()->assertRedirect(route('dashboard.gudang'));
        $this->assertAuthenticatedAs($pending);
    }

    public function test_reject_blocks_login_and_can_be_reversed(): void
    {
        $supervisor = $this->userWithRole('SUPERVISOR');
        $pending = User::factory()->create(['email' => 'asing@gmail.com', 'status' => 'MENUNGGU']);

        $this->actingAs($supervisor)->patch(route('account-approvals.reject', $pending->id))->assertSessionHasNoErrors();
        $this->assertSame('DITOLAK', $pending->fresh()->status);
        $this->assertTrue(AuditTrail::where('action', 'REJECT_ACCOUNT')->where('user_id', $supervisor->id)->exists());

        $this->post(route('logout'));
        $this->fakeGoogle('asing@gmail.com', 'google-asing');
        $this->googleCallback()->assertSessionHasErrors('email');
        $this->assertGuest();

        // Keliru menolak: setujui dari daftar "Pernah ditolak"
        $this->actingAs($supervisor)->patch(route('account-approvals.approve', $pending->id), ['role' => 'STAFF_GUDANG', 'workspace_default' => 'GUDANG'])
            ->assertSessionHasNoErrors();
        $this->assertSame('AKTIF', $pending->fresh()->status);
    }

    public function test_role_limits_and_access(): void
    {
        $supervisor = $this->userWithRole('SUPERVISOR');
        $pending = User::factory()->create(['status' => 'MENUNGGU']);

        // Supervisor tidak bisa memberi role Supervisor atau Owner
        foreach (['SUPERVISOR', 'OWNER'] as $role) {
            $this->actingAs($supervisor)->patch(route('account-approvals.approve', $pending->id), ['role' => $role, 'workspace_default' => 'GUDANG'])
                ->assertSessionHasErrors('role');
        }
        // Owner pun tidak memberi Owner dari halaman ini
        $this->actingAs($this->userWithRole('OWNER'))->patch(route('account-approvals.approve', $pending->id), ['role' => 'OWNER', 'workspace_default' => 'GUDANG'])
            ->assertSessionHasErrors('role');
        $this->assertSame('MENUNGGU', $pending->fresh()->status);

        // Akun aktif tidak bisa diubah lewat halaman ini
        $active = $this->userWithRole('STAFF_GUDANG');
        $this->actingAs($supervisor)->patch(route('account-approvals.reject', $active->id))->assertNotFound();

        // Staf dan admin gudang tidak bisa membuka halaman persetujuan
        foreach (['STAFF_GUDANG', 'ADMIN_GUDANG'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('account-approvals.index'))->assertForbidden();
            $this->patch(route('account-approvals.approve', $pending->id), ['role' => 'STAFF_GUDANG', 'workspace_default' => 'GUDANG'])->assertForbidden();
        }
        $this->assertSame('MENUNGGU', $pending->fresh()->status);
    }

    public function test_pending_user_session_is_logged_out_and_password_login_refused(): void
    {
        $pending = User::factory()->create(['email' => 'tunggu@gmail.com', 'status' => 'MENUNGGU', 'password' => 'rahasia-sekali-123']);

        $this->post(route('login'), ['email' => 'tunggu@gmail.com', 'password' => 'rahasia-sekali-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($pending)->get(route('dashboard.gudang'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_clean_name_keeps_letters_and_spaces_only(): void
    {
        $this->assertSame('Jose Garcia', GoogleLogin::cleanName('José García', 'x@y.id'));
        $this->assertSame('rina gudang', GoogleLogin::cleanName('🙂', 'rina.gudang99@gmail.com'));
        $this->assertSame('Pengguna Google', GoogleLogin::cleanName('', '123@gmail.com'));
    }
}
