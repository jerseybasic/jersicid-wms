<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Services\DeviceTrust;
use App\Models\AuditTrail;
use App\Models\LoginOtp;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

/**
 * Login dengan password + kode verifikasi ke email akun, "Ingat saya" (perangkat diingat, tanpa kode),
 * dan keluar dari perangkat lain.
 */
class LoginVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Login password; mengembalikan kode yang "terkirim" ke email */
    private function passwordLogin(string $email, string $password = 'rahasia-123', bool $remember = false): ?string
    {
        $this->post(route('login'), ['email' => $email, 'password' => $password, 'remember' => $remember ? '1' : null])
            ->assertRedirect(route('login.verify'));

        return Mail::sent(LoginCodeMail::class)->last()?->code;
    }

    private function recallerCookie($response)
    {
        return collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === Auth::guard()->getRecallerName());
    }

    public function test_correct_password_alone_does_not_open_the_account(): void
    {
        $owner = User::factory()->role('OWNER')->create(['email' => 'owner@jersic.id', 'password' => 'rahasia-123']);

        $code = $this->passwordLogin('owner@jersic.id');

        $this->assertGuest();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        Mail::assertSent(LoginCodeMail::class, fn ($mail) => $mail->hasTo('owner@jersic.id'));
        $this->assertNotSame($code, LoginOtp::first()->code_hash, 'Kode disimpan sebagai hash');

        // Halaman lain tetap tertutup sebelum kode diketik
        $this->get(route('dashboard.owner'))->assertRedirect(route('login'));
        $this->get(route('login.verify'))->assertOk()->assertSee('ow***@jersic.id');

        $this->post(route('login.verify'), ['code' => $code])->assertRedirect(route('dashboard.owner'));
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue(AuditTrail::where('action', 'OTP_SENT')->where('user_id', $owner->id)->exists());
        $this->assertSame('kode email', AuditTrail::where('action', 'LOGIN')->where('user_id', $owner->id)->first()->new_values['verifikasi']);
    }

    public function test_wrong_password_sends_no_code(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);

        $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'salah'])->assertSessionHasErrors('email');

        Mail::assertNothingSent();
        $this->get(route('login.verify'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_code_is_single_use(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $code = $this->passwordLogin('rina@jersic.id');
        $this->post(route('login.verify'), ['code' => $code])->assertRedirect();
        $this->post(route('logout'));

        // Kode yang sama tidak bisa dipakai lagi
        $this->travel(61)->seconds();
        $this->passwordLogin('rina@jersic.id');
        $this->post(route('login.verify'), ['code' => $code === '000000' ? '111111' : $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wrong_code_five_times_burns_the_code(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $code = $this->passwordLogin('rina@jersic.id');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('login.verify'), ['code' => $wrong])
                ->assertSessionHasErrors(['code' => 'Kode salah. Sisa ' . (5 - $i) . ' kali percobaan.']);
        }
        $this->post(route('login.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post(route('login.verify'), ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(6, AuditTrail::where('action', 'LOGIN_OTP_FAILED')->count());
    }

    public function test_code_expires_after_ten_minutes(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $code = $this->passwordLogin('rina@jersic.id');

        $this->travel(11)->minutes();
        $this->post(route('login.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_resend_is_limited_and_replaces_old_code(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $first = $this->passwordLogin('rina@jersic.id');

        $this->post(route('login.verify.resend'))->assertSessionHasErrors('code');
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->post(route('login.verify.resend'))->assertSessionHas('success');
        Mail::assertSentCount(2);
        $second = Mail::sent(LoginCodeMail::class)->last()->code;

        if ($first !== $second) {
            $this->post(route('login.verify'), ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post(route('login.verify'), ['code' => $second])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_cancel_and_deactivated_account_end_verification(): void
    {
        $user = User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $code = $this->passwordLogin('rina@jersic.id');

        $user->update(['status' => 'NONAKTIF']);
        $this->post(route('login.verify'), ['code' => $code])->assertRedirect(route('login'));
        $this->assertGuest();

        $user->update(['status' => 'AKTIF']);
        $this->travel(61)->seconds();
        $this->passwordLogin('rina@jersic.id');
        $this->post(route('login.verify.cancel'))->assertRedirect(route('login'));
        $this->get(route('login.verify'))->assertRedirect(route('login'));
    }

    public function test_mail_failure_keeps_account_closed_with_clear_message(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP mati'));

        $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'rahasia-123'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, LoginOtp::count());
    }

    public function test_verification_can_be_switched_off_when_smtp_is_broken(): void
    {
        config(['auth.login_email_otp' => false]);
        $user = User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);

        $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'rahasia-123'])->assertRedirect(route('gudang.tugas'));
        $this->assertAuthenticatedAs($user);
        Mail::assertNothingSent();
    }

    public function test_remember_choice_survives_verification_and_lasts_400_days(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);

        $code = $this->passwordLogin('rina@jersic.id');
        $this->assertNull($this->recallerCookie($this->post(route('login.verify'), ['code' => $code])));
        $this->post(route('logout'));

        $this->travel(61)->seconds();
        $code = $this->passwordLogin('rina@jersic.id', remember: true);
        $cookie = $this->recallerCookie($this->post(route('login.verify'), ['code' => $code]));
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays(400)->timestamp, $cookie->getExpiresTime(), 120);
    }

    /** Login password di "perangkat" yang membawa cookie perangkat-diingat (bila ada) */
    private function loginOnDevice(?string $deviceCookie, bool $remember)
    {
        // Cookie hanya untuk permintaan ini (test client menyimpannya untuk permintaan berikutnya)
        $this->unencryptedCookies = $deviceCookie ? [DeviceTrust::COOKIE => $deviceCookie] : [];

        return $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'rahasia-123', 'remember' => $remember ? '1' : null]);
    }

    private function deviceCookie($response): ?string
    {
        return collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === DeviceTrust::COOKIE && $c->getValue())?->getValue();
    }

    public function test_remember_me_skips_code_on_this_device_until_unchecked(): void
    {
        $user = User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);

        // Pertama kali: tetap pakai kode, lalu perangkat diingat
        $code = $this->passwordLogin('rina@jersic.id', remember: true);
        $device = $this->deviceCookie($this->post(route('login.verify'), ['code' => $code]));
        $this->assertNotNull($device);
        $this->assertSame(1, TrustedDevice::where('user_id', $user->id)->count());
        $this->post(route('logout'));
        $this->flushSession();

        // Login lagi dengan "Ingat saya": langsung masuk, tanpa email kode
        $this->loginOnDevice($device, true)->assertRedirect(route('gudang.tugas'));
        $this->assertAuthenticatedAs($user);
        Mail::assertSentCount(1);
        $this->assertSame('perangkat diingat', AuditTrail::where('action', 'LOGIN')->latest('id')->first()->new_values['verifikasi']);
        $this->post(route('logout'));
        $this->flushSession();

        // "Ingat saya" dimatikan: perangkat dilupakan dan kode diminta lagi
        $this->travel(61)->seconds();
        $this->loginOnDevice($device, false)->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $this->assertSame(0, TrustedDevice::count());
        Mail::assertSentCount(2);
        $this->flushSession();

        // Dicentang lagi pun tetap butuh kode sekali, karena perangkat sudah dilupakan
        $this->travel(61)->seconds();
        $this->loginOnDevice($device, true)->assertRedirect(route('login.verify'));
        $this->assertGuest();
    }

    public function test_remembered_device_does_not_help_another_account_or_other_devices(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $budi = User::factory()->create(['email' => 'budi@jersic.id', 'password' => 'rahasia-123']);

        $code = $this->passwordLogin('rina@jersic.id', remember: true);
        $device = $this->deviceCookie($this->post(route('login.verify'), ['code' => $code]));
        $this->post(route('logout'));
        $this->flushSession();

        // Akun lain di perangkat yang sama tetap diminta kode
        $this->unencryptedCookies = [DeviceTrust::COOKIE => $device];
        $this->post(route('login'), ['email' => 'budi@jersic.id', 'password' => 'rahasia-123', 'remember' => '1'])
            ->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $this->flushSession();

        // Perangkat lain (tanpa cookie) tetap diminta kode
        $this->travel(61)->seconds();
        $this->loginOnDevice(null, true)->assertRedirect(route('login.verify'));
        $this->assertGuest();
    }

    public function test_sign_out_other_devices_forgets_their_remembered_status(): void
    {
        $user = User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $code = $this->passwordLogin('rina@jersic.id', remember: true);
        $this->deviceCookie($this->post(route('login.verify'), ['code' => $code]));
        TrustedDevice::create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'hp-lain')]);
        $this->assertSame(2, TrustedDevice::count());

        $this->actingAs($user)->post(route('settings.logout-other-devices'));

        $this->assertSame(0, TrustedDevice::where('token_hash', hash('sha256', 'hp-lain'))->count());
    }

    public function test_logout_keeps_other_devices_but_button_signs_them_all_out(): void
    {
        $user = User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $this->post(route('login.verify'), ['code' => $this->passwordLogin('rina@jersic.id', remember: true)]);
        $token = $user->fresh()->remember_token;

        $this->post(route('logout'));
        $this->assertSame($token, $user->fresh()->remember_token);

        $this->actingAs($user)->from(route('settings.update-profile'))
            ->post(route('settings.logout-other-devices'))
            ->assertRedirect(route('settings.update-profile'))
            ->assertSessionHas('success');
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditTrail::where('action', 'LOGOUT_OTHER_DEVICES')->where('user_id', $user->id)->exists());
    }

    public function test_google_login_needs_no_code_and_respects_remember(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret', 'services.google.redirect' => 'https://wms.test/cb']);
        $user = User::factory()->create(['email' => 'rina@jersic.id']);

        $google = (new SocialiteUser)->setRaw(['sub' => 'g-1', 'email' => 'rina@jersic.id', 'email_verified' => true, 'name' => 'Rina'])
            ->map(['id' => 'g-1', 'email' => 'rina@jersic.id', 'name' => 'Rina']);
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('with')->andReturnSelf();
        $provider->shouldReceive('redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
        $provider->shouldReceive('user')->andReturn($google);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google', ['remember' => 1]))->assertRedirect();
        $response = $this->get(route('auth.google.callback', ['code' => 'a', 'state' => 'b']));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($this->recallerCookie($response));
        Mail::assertNothingSent();
    }
}
