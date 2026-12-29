<?php

namespace App\Actions\OAuth;

use Laravel\Passport\Client;

/**
 * Idempotently provisions the OAuth2 client used by the Snipe-IT mobile app
 * to log in via the authorization-code + PKCE flow.
 *
 * The mobile app hard-codes an OAuth Client ID into its login screen and does
 * not ship a client secret, so this client MUST:
 *   - use the fixed redirect URI the app is registered to handle,
 *   - be a PUBLIC client (empty secret), otherwise Passport demands a secret
 *     at the token endpoint and the app's code exchange fails with
 *     "invalid_client",
 *   - not be revoked, otherwise Passport's findActive() cannot resolve it.
 *
 * These properties are NOT satisfiable through the admin "Create Client" form:
 *   - the form validates the redirect with the `url` rule, which rejects the
 *     app's custom scheme (com.grokability.snipeitmobile://home),
 *   - ClientRepository::create defaults to a confidential client and mints a
 *     secret.
 *
 * So a dedicated provisioning path is needed. This Action is the single source
 * of truth shared by the /api/v1/client route, the snipeit:oauth:mobile-client
 * artisan command, and the admin settings Livewire button. It is safe to run
 * repeatedly: it returns the existing client if healthy, un-revokes /
 * normalizes it if broken, and only creates a new row when one is missing —
 * preserving the client ID the mobile app already has on file.
 */
class ProvisionMobileOAuthClientAction
{
    /** Display name shown in the admin OAuth client list. */
    public const NAME = 'Snipe-IT Mobile App';

    /**
     * Fixed redirect URI. This is the Android app's registered custom scheme;
     * the value is mirrored in the mobile source and must never change without
     * a coordinated app release.
     */
    public const REDIRECT = 'com.grokability.snipeitmobile://home';

    /**
     * Ensure a usable public mobile OAuth client exists.
     *
     * @return array{client: \Laravel\Passport\Client, status: 'created'|'unrevoked'|'normalized'|'ok'}
     */
    public static function run(): array
    {
        $client = Client::query()
            ->where('redirect', self::REDIRECT)
            ->orderBy('id')
            ->first();

        if ($client === null) {
            $client = Client::create([
                'name' => self::NAME,
                'user_id' => null,
                'secret' => '', // public PKCE client — no secret
                'provider' => null,
                'redirect' => self::REDIRECT,
                'personal_access_client' => false,
                'password_client' => false,
                'revoked' => false,
            ]);

            return ['client' => $client, 'status' => 'created'];
        }

        $wasRevoked = (bool) $client->revoked;
        $needsFix = $wasRevoked;

        // Guarantee a public client: a non-empty secret makes Passport treat
        // it as confidential, which breaks the app's secret-less token exchange.
        if ($client->secret !== null && $client->secret !== '') {
            $client->secret = '';
            $needsFix = true;
        }

        if ($client->name !== self::NAME) {
            $client->name = self::NAME;
            $needsFix = true;
        }

        if ($wasRevoked) {
            $client->revoked = false;
        }

        if (! $needsFix) {
            return ['client' => $client, 'status' => 'ok'];
        }

        $client->save();

        return [
            'client' => $client,
            'status' => $wasRevoked ? 'unrevoked' : 'normalized',
        ];
    }
}
