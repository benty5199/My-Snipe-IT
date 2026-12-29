<?php

namespace Tests\Feature\Settings;

use App\Actions\OAuth\ProvisionMobileOAuthClientAction;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Client;
use Tests\TestCase;

class ProvisionMobileOAuthClientTest extends TestCase
{
    public function test_provision_creates_a_public_mobile_client_when_missing(): void
    {
        $this->assertDatabaseCount('oauth_clients', 0);

        $result = ProvisionMobileOAuthClientAction::run();

        $this->assertSame('created', $result['status']);
        $this->assertDatabaseCount('oauth_clients', 1);
        $this->assertDatabaseHas('oauth_clients', [
            'id' => $result['client']->id,
            'name' => ProvisionMobileOAuthClientAction::NAME,
            'redirect' => ProvisionMobileOAuthClientAction::REDIRECT,
            'secret' => '', // public PKCE client — no secret
            'personal_access_client' => 0,
            'password_client' => 0,
            'revoked' => 0,
        ]);
        $this->assertFalse($result['client']->confidential());
    }

    public function test_provision_is_idempotent_and_preserves_the_client_id(): void
    {
        $first = ProvisionMobileOAuthClientAction::run();
        $second = ProvisionMobileOAuthClientAction::run();

        $this->assertSame('created', $first['status']);
        $this->assertSame('ok', $second['status']);
        $this->assertSame($first['client']->id, $second['client']->id);
        $this->assertDatabaseCount('oauth_clients', 1);
    }

    public function test_provision_unrevokes_an_existing_revoked_mobile_client(): void
    {
        $client = Client::create([
            'name' => ProvisionMobileOAuthClientAction::NAME,
            'user_id' => null,
            'secret' => '',
            'redirect' => ProvisionMobileOAuthClientAction::REDIRECT,
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => true,
        ]);

        $result = ProvisionMobileOAuthClientAction::run();

        $this->assertSame('unrevoked', $result['status']);
        $this->assertSame($client->id, $result['client']->id);
        $this->assertDatabaseHas('oauth_clients', [
            'id' => $client->id,
            'revoked' => 0,
            'secret' => '',
        ]);
        $this->assertDatabaseCount('oauth_clients', 1);
    }

    public function test_provision_normalizes_a_confidential_mobile_client_to_public(): void
    {
        // Mirrors what happens if someone tries (incorrectly) to provision the
        // mobile client via the admin "Create Client" form, which mints a
        // secret and therefore creates a confidential client the app cannot use.
        $client = Client::create([
            'name' => 'Misconfigured Mobile Client',
            'user_id' => null,
            'secret' => 'should-not-exist',
            'redirect' => ProvisionMobileOAuthClientAction::REDIRECT,
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => false,
        ]);

        $result = ProvisionMobileOAuthClientAction::run();

        $this->assertSame('normalized', $result['status']);
        $this->assertSame($client->id, $result['client']->id);
        $this->assertDatabaseHas('oauth_clients', [
            'id' => $client->id,
            'name' => ProvisionMobileOAuthClientAction::NAME,
            'secret' => '',
            'revoked' => 0,
        ]);
        $this->assertFalse($result['client']->confidential());
    }

    public function test_artisan_command_provisions_the_mobile_client(): void
    {
        Artisan::call('snipeit:oauth:mobile-client');

        $this->assertDatabaseCount('oauth_clients', 1);
        $this->assertDatabaseHas('oauth_clients', [
            'redirect' => ProvisionMobileOAuthClientAction::REDIRECT,
            'secret' => '',
            'revoked' => 0,
        ]);
    }

    public function test_artisan_command_force_option_issues_a_new_client_id(): void
    {
        $original = ProvisionMobileOAuthClientAction::run()['client'];

        Artisan::call('snipeit:oauth:mobile-client', ['--force' => true]);

        $fresh = Client::query()
            ->where('redirect', ProvisionMobileOAuthClientAction::REDIRECT)
            ->sole();

        $this->assertNotSame($original->id, $fresh->id);
        $this->assertSame('', $fresh->secret);
        $this->assertFalse((bool) $fresh->revoked);
    }
}
