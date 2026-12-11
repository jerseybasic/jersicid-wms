<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laragear\WebAuthn\Models\WebAuthnCredential;
use Tests\TestCase;

/**
 * Passkey (sidik jari / Face ID) dengan kriptografi sungguhan:
 * test ini berperan sebagai "HP" yang membuat kunci P-256 dan menandatangani tantangan server.
 */
class PasskeyLoginTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'http://localhost';

    protected function setUp(): void
    {
        parent::setUp();
        // Abaikan WEBAUTHN_ID/WEBAUTHN_ORIGINS di .env server: tes ini berperan sebagai browser di localhost
        config(['app.url' => self::ORIGIN, 'webauthn.relying_party.id' => null, 'webauthn.origins' => null]);
    }

    // ==================== "HP" PALSU ====================

    /** Daftarkan perangkat lewat dua langkah (opsi → simpan). Mengembalikan [credentialId, privateKey, userHandle]. */
    private function registerDevice(User $user, ?string $alias = 'HP Rina'): array
    {
        $this->actingAs($user);
        $options = $this->postJson(route('settings.passkey.register.options'))->assertOk()->json();

        $this->assertSame('required', $options['authenticatorSelection']['residentKey']);
        $this->assertSame($user->email, $options['user']['name']);

        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $details = openssl_pkey_get_details($key);
        $credentialId = random_bytes(16);

        $cose = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => ['b' => str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)], -3 => ['b' => str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)]]);
        $authData = hash('sha256', 'localhost', true) . chr(0x45) . pack('N', 0)
            . str_repeat("\0", 16) . pack('n', strlen($credentialId)) . $credentialId . $cose;
        $attestation = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => ['b' => $authData]]);
        $clientData = json_encode(['type' => 'webauthn.create', 'challenge' => $options['challenge'], 'origin' => self::ORIGIN]);

        $this->postJson(route('settings.passkey.register'), [
            'alias' => $alias,
            'id' => self::b64($credentialId),
            'rawId' => self::b64($credentialId),
            'type' => 'public-key',
            'response' => ['clientDataJSON' => self::b64($clientData), 'attestationObject' => self::b64($attestation)],
        ])->assertOk()->assertJsonStructure(['message']);

        // Seperti browser: user handle disimpan apa adanya (teks hex) sebagai byte
        return [self::b64($credentialId), $key, self::b64($options['user']['id'])];
    }

    /** Masuk dengan passkey: minta tantangan sebagai tamu, tanda tangani, kirim */
    private function passkeyLogin(string $credentialId, $key, ?string $userHandle, array $extra = [], bool $tamper = false)
    {
        Auth::logout();
        $this->app['auth']->forgetGuards();

        $options = $this->postJson(route('passkey.login.options'))->assertOk()->json();
        $this->assertArrayNotHasKey('allowCredentials', $options, 'Tanpa email: HP yang memilih passkey-nya');

        $authData = hash('sha256', 'localhost', true) . chr(0x05) . pack('N', 1);
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => $options['challenge'], 'origin' => self::ORIGIN]);
        openssl_sign($authData . hash('sha256', $clientData, true), $signature, $key, OPENSSL_ALGO_SHA256);
        if ($tamper) {
            $signature[10] = chr(ord($signature[10]) ^ 0xFF);
        }

        return $this->postJson(route('passkey.login'), [
            ...$extra,
            'id' => $credentialId,
            'rawId' => $credentialId,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64($clientData),
                'authenticatorData' => self::b64($authData),
                'signature' => self::b64($signature),
                'userHandle' => $userHandle,
            ],
        ]);
    }

    private static function b64(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** CBOR secukupnya untuk WebAuthn: int, teks, byte (['b' => ...]), map */
    private static function cbor(mixed $value): string
    {
        $head = static function (int $major, int $len): string {
            return match (true) {
                $len < 24 => chr(($major << 5) | $len),
                $len < 256 => chr(($major << 5) | 24) . chr($len),
                default => chr(($major << 5) | 25) . pack('n', $len),
            };
        };

        if (is_int($value)) {
            return $value >= 0 ? $head(0, $value) : $head(1, -1 - $value);
        }
        if (is_string($value)) {
            return $head(3, strlen($value)) . $value;
        }
        if (is_array($value) && array_keys($value) === ['b']) {
            return $head(2, strlen($value['b'])) . $value['b'];
        }
        $out = $head(5, count($value));
        foreach ($value as $k => $v) {
            $out .= self::cbor($k) . self::cbor($v);
        }

        return $out;
    }

    // ==================== TES ====================

    public function test_login_page_offers_passkey_remember_and_email_code(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('Masuk dengan sidik jari / passkey')
            ->assertSee('Tetap masuk 30 hari')
            ->assertDontSee('Kirim kode masuk ke email')
            ->assertSee('data-passkey-login', false);
    }

    public function test_register_device_then_login_with_one_touch(): void
    {
        $user = User::factory()->role('ADMIN_GUDANG')->create();
        [$id, $key, $handle] = $this->registerDevice($user, 'HP Rina');

        $credential = WebAuthnCredential::find($id);
        $this->assertSame('HP Rina', $credential->alias);
        $this->assertSame($user->id, $credential->authenticatable_id);
        $this->assertTrue(AuditTrail::where('action', 'PASSKEY_REGISTER')->where('user_id', $user->id)->exists());

        $this->passkeyLogin($id, $key, $handle)
            ->assertOk()
            ->assertJson(['redirect' => route('dashboard.gudang')]);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($credential->fresh()->last_used_at);
        $log = AuditTrail::where('action', 'LOGIN_PASSKEY')->where('user_id', $user->id)->first();
        $this->assertSame('HP Rina', $log->new_values['perangkat']);
    }

    public function test_device_name_is_filled_automatically(): void
    {
        $user = User::factory()->create();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36');
        [$id] = $this->registerDevice($user, '');

        $this->assertSame('Chrome di Android', WebAuthnCredential::find($id)->alias);
    }

    public function test_passkey_login_with_remember_keeps_device_signed_in_for_30_days(): void
    {
        $user = User::factory()->create();
        [$id, $key, $handle] = $this->registerDevice($user);

        $response = $this->passkeyLogin($id, $key, $handle, ['remember' => true])->assertOk();

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === Auth::guard()->getRecallerName());
        $this->assertNotNull($cookie, 'Cookie "Tetap masuk" harus dipasang');
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $cookie->getExpiresTime(), 120);
    }

    public function test_inactive_or_pending_account_cannot_login_with_passkey(): void
    {
        $user = User::factory()->create();
        [$id, $key, $handle] = $this->registerDevice($user);

        $user->update(['status' => 'MENUNGGU']);
        $this->passkeyLogin($id, $key, $handle)->assertStatus(422)
            ->assertJson(['message' => 'Pendaftaran Anda masih menunggu persetujuan Owner.']);
        $this->assertGuest();

        $user->update(['status' => 'NONAKTIF']);
        $this->passkeyLogin($id, $key, $handle)->assertStatus(422)
            ->assertJson(['message' => 'Akun Anda tidak aktif. Hubungi Owner.']);
        $this->assertGuest();

        $this->assertSame(2, AuditTrail::where('action', 'LOGIN_PASSKEY_FAILED')->where('user_id', $user->id)->count());
    }

    public function test_wrong_signature_or_deleted_passkey_is_rejected(): void
    {
        $user = User::factory()->create();
        [$id, $key, $handle] = $this->registerDevice($user);

        $this->passkeyLogin($id, $key, $handle, [], tamper: true)->assertStatus(422);
        $this->assertGuest();

        WebAuthnCredential::whereKey($id)->delete();
        $this->passkeyLogin($id, $key, $handle)->assertStatus(422)->assertJson(['unknown_credential' => true]);
        $this->assertGuest();
    }

    public function test_guest_cannot_register_a_passkey(): void
    {
        $this->postJson(route('settings.passkey.register.options'))->assertStatus(401);
        $this->postJson(route('settings.passkey.register'), [])->assertStatus(401);
    }

    public function test_profile_lists_and_deletes_only_own_passkeys(): void
    {
        $rina = User::factory()->create(['name' => 'Rina Gudang']);
        $budi = User::factory()->create(['name' => 'Budi Gudang']);
        [$rinaKey] = $this->registerDevice($rina, 'HP Rina');
        [$budiKey] = $this->registerDevice($budi, 'HP Budi');
        $this->flushSession();

        $this->actingAs($rina)->get(route('settings.update-profile'))->assertOk()
            ->assertSee('Masuk dengan sidik jari / passkey')
            ->assertSee('HP Rina')
            ->assertDontSee('HP Budi')
            ->assertSee('Keluarkan perangkat lain');

        // Tidak bisa menghapus passkey orang lain
        $this->actingAs($rina)->delete(route('settings.passkey.destroy', $budiKey))->assertNotFound();
        $this->assertNotNull(WebAuthnCredential::find($budiKey));

        $this->actingAs($rina)->delete(route('settings.passkey.destroy', $rinaKey))->assertRedirect()->assertSessionHas('success');
        $this->assertNull(WebAuthnCredential::find($rinaKey));
        $this->assertTrue(AuditTrail::where('action', 'PASSKEY_DELETE')->where('user_id', $rina->id)->exists());
    }
}
