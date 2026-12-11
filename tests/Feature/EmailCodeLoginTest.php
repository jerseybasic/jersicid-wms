<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\AuditTrail;
use App\Models\LoginOtp;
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
 * Kode masuk 6 digit lewat email, "Tetap masuk 30 hari", dan keluar dari perangkat lain.
 */
class EmailCodeLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Minta kode dan ambil kode dari email yang "terkirim" */
    private function requestCode(string $email, bool $remember = false): ?string
    {
        $this->post(route('login.email-code.send'), ['email' => $email, 'remember' => $remember ? '1' : null])
            ->assertRedirect(route('login.email-code.verify'));

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    private function recallerCookie($response)
    {
        return collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === Auth::guard()->getRecallerName());
    }

    public function test_code_is_emailed_and_logs_in_once(): void
    {
        $user = User::factory()->role('OWNER')->create(['email' => 'owner@jersic.id']);

        $this->get(route('login.email-code'))->assertOk()->assertSee('Kirim kode');
        $code = $this->requestCode('Owner@Jersic.id');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        Mail::assertSent(LoginCodeMail::class, fn ($mail) => $mail->hasTo('owner@jersic.id'));
        $this->assertNotSame($code, LoginOtp::first()->code_hash, 'Kode disimpan sebagai hash');

        $this->get(route('login.email-code.verify'))->assertOk()->assertSee('ow***@jersic.id');

        $this->post(route('login.email-code.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard.owner'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditTrail::where('action', 'OTP_SENT')->where('user_id', $user->id)->exists());
        $this->assertTrue(AuditTrail::where('action', 'LOGIN_OTP')->where('user_id', $user->id)->exists());

        // Sekali pakai
        $this->post(route('logout'));
        $this->post(route('login.email-code.send'), ['email' => 'owner@jersic.id']); // simpan email di sesi lagi (dibatasi, tidak kirim)
        $this->post(route('login.email-code.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_wrong_code_five_times_burns_the_code(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id']);
        $code = $this->requestCode('rina@jersic.id');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('login.email-code.verify'), ['code' => $wrong])
                ->assertSessionHasErrors(['code' => 'Kode salah. Sisa ' . (5 - $i) . ' kali percobaan.']);
        }
        $this->post(route('login.email-code.verify'), ['code' => $wrong])->assertSessionHasErrors('code');

        // Kode yang benar pun sudah tidak berlaku
        $this->post(route('login.email-code.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame(6, AuditTrail::where('action', 'LOGIN_OTP_FAILED')->count());
    }

    public function test_code_expires_after_ten_minutes(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id']);
        $code = $this->requestCode('rina@jersic.id');

        $this->travel(11)->minutes();
        $this->post(route('login.email-code.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_new_code_replaces_old_and_resend_is_limited(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id']);
        $first = $this->requestCode('rina@jersic.id');

        // Dalam 1 menit: tidak dikirim lagi
        $this->post(route('login.email-code.send'), ['email' => 'rina@jersic.id'])->assertSessionHasErrors('code');
        Mail::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->post(route('login.email-code.send'), ['email' => 'rina@jersic.id']);
        Mail::assertSentCount(2);
        $second = Mail::sent(LoginCodeMail::class)->last()->code;

        if ($first !== $second) {
            $this->post(route('login.email-code.verify'), ['code' => $first])->assertSessionHasErrors('code');
        }
        $this->post(route('login.email-code.verify'), ['code' => $second])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_unknown_or_pending_email_gets_no_code_but_same_message(): void
    {
        User::factory()->create(['email' => 'baru@gmail.com', 'status' => 'MENUNGGU']);

        foreach (['tidakada@jersic.id', 'baru@gmail.com'] as $email) {
            $this->post(route('login.email-code.send'), ['email' => $email])
                ->assertRedirect(route('login.email-code.verify'))
                ->assertSessionHas('success');
        }

        Mail::assertNothingSent();
        $this->post(route('login.email-code.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_mail_failure_shows_message_instead_of_error_page(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id']);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP mati'));

        $this->post(route('login.email-code.send'), ['email' => 'rina@jersic.id'])
            ->assertRedirect(route('login.email-code'))
            ->assertSessionHasErrors('email');
        $this->assertSame(0, LoginOtp::count());
    }

    public function test_code_login_with_remember_sets_30_day_cookie(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id']);
        $code = $this->requestCode('rina@jersic.id', remember: true);

        $this->get(route('login.email-code.verify'))->assertSee('name="remember" value="1" checked', false);
        $response = $this->post(route('login.email-code.verify'), ['code' => $code, 'remember' => '1']);

        $cookie = $this->recallerCookie($response);
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $cookie->getExpiresTime(), 120);
    }

    public function test_password_login_remember_lasts_30_days_and_without_it_no_cookie(): void
    {
        User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);

        $without = $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $this->assertNull($this->recallerCookie($without));
        $this->post(route('logout'));

        $with = $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'rahasia-123', 'remember' => '1']);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $this->recallerCookie($with)->getExpiresTime(), 120);
        $this->assertTrue(AuditTrail::where('action', 'LOGIN')->latest('id')->first()->new_values['tetap_masuk']);
    }

    public function test_logout_keeps_other_devices_but_button_signs_them_all_out(): void
    {
        $user = User::factory()->create(['email' => 'rina@jersic.id', 'password' => 'rahasia-123']);
        $this->post(route('login'), ['email' => 'rina@jersic.id', 'password' => 'rahasia-123', 'remember' => '1']);
        $token = $user->fresh()->remember_token;

        // Keluar di satu perangkat: "Tetap masuk" di HP lain tetap berlaku
        $this->post(route('logout'));
        $this->assertSame($token, $user->fresh()->remember_token);

        // Tombol di Profil: token diganti, perangkat ini tetap masuk
        $this->actingAs($user)->from(route('settings.update-profile'))
            ->post(route('settings.logout-other-devices'))
            ->assertRedirect(route('settings.update-profile'))
            ->assertSessionHas('success');
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditTrail::where('action', 'LOGOUT_OTHER_DEVICES')->where('user_id', $user->id)->exists());
    }

    public function test_google_login_respects_remember_choice(): void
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
    }
}
