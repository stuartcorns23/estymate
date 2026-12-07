<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\TestCase;
use Webauthn\AuthenticatorData;
use Webauthn\PublicKeyCredentialRequestOptions;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private function passkeyFor(User $user, string $name = 'iPhone'): Passkey
    {
        return $user->passkeys()->create([
            'name' => $name,
            'credential_id' => 'credential-'.$name.'-'.$user->id,
            'credential' => ['publicKey' => 'secret-looking-bytes'],
        ]);
    }

    /**
     * A structurally valid assertion. The passkey check itself is mocked,
     * since a real one needs a device to sign the challenge.
     *
     * @return array<string, mixed>
     */
    private function assertion(): array
    {
        $rawId = random_bytes(16);

        return [
            'id' => Base64UrlSafe::encodeUnpadded($rawId),
            'type' => 'public-key',
            'rawId' => Base64UrlSafe::encodeUnpadded($rawId),
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded((string) json_encode([
                    'type' => 'webauthn.get',
                    'challenge' => Base64UrlSafe::encodeUnpadded(random_bytes(32)),
                    'origin' => 'http://localhost',
                ])),
                'authenticatorData' => Base64UrlSafe::encodeUnpadded(hash('sha256', 'localhost', true).chr(AuthenticatorData::FLAG_UP).pack('N', 0)),
                'signature' => Base64UrlSafe::encodeUnpadded(random_bytes(64)),
            ],
        ];
    }

    private function withVerificationOptions(): static
    {
        return $this->withSession([
            'passkey.verification_options' => WebAuthn::toJson(PublicKeyCredentialRequestOptions::create(challenge: random_bytes(32), rpId: 'localhost')),
        ]);
    }

    public function test_guests_get_passkey_login_options_for_the_app_domain()
    {
        $this->getJson('/passkeys/login/options')
            ->assertOk()
            ->assertJsonPath('options.rpId', 'localhost')
            ->assertJsonStructure(['options' => ['challenge']]);
    }

    public function test_signing_in_with_a_passkey_goes_to_the_dashboard_and_counts_as_a_password_confirmation()
    {
        $user = User::factory()->create();
        $passkey = $this->passkeyFor($user);

        $this->mock(VerifyPasskey::class)->shouldReceive('__invoke')->once()->andReturn($passkey);

        $this->withVerificationOptions()
            ->postJson('/passkeys/login', ['credential' => $this->assertion()])
            ->assertOk()
            ->assertJsonPath('redirect', url('/dashboard'))
            ->assertSessionHas('auth.password_confirmed_at');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_failed_passkey_does_not_sign_in()
    {
        $this->withVerificationOptions()
            ->postJson('/passkeys/login', ['credential' => $this->assertion()])
            ->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_logging_in_with_a_password_counts_as_a_password_confirmation()
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_the_passkeys_page_lists_the_users_passkeys_without_their_key_data()
    {
        $user = User::factory()->create();
        $this->passkeyFor($user, 'iPhone');
        $this->passkeyFor(User::factory()->create(), 'Someone else');

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/settings/passkeys')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/passkeys')
                ->has('passkeys', 1)
                ->where('passkeys.0.name', 'iPhone')
                ->missing('passkeys.0.credential'));
    }

    public function test_the_passkeys_page_asks_for_the_password_first()
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/passkeys')
            ->assertRedirect('/confirm-password');
    }

    public function test_adding_a_passkey_needs_a_recent_confirmation()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/user/passkeys/options')->assertStatus(423);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/user/passkeys/options')
            ->assertOk()
            ->assertJsonPath('options.rp.id', 'localhost')
            ->assertJsonPath('options.user.name', $user->email);
    }

    public function test_users_can_remove_their_own_passkeys_only()
    {
        $user = User::factory()->create();
        $mine = $this->passkeyFor($user, 'Mine');
        $theirs = $this->passkeyFor(User::factory()->create(), 'Theirs');

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from('/settings/passkeys')
            ->delete("/user/passkeys/{$theirs->id}")
            ->assertForbidden();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from('/settings/passkeys')
            ->delete("/user/passkeys/{$mine->id}")
            ->assertRedirect('/settings/passkeys');

        $this->assertModelMissing($mine);
        $this->assertModelExists($theirs);
    }
}
