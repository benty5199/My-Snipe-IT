<?php

namespace App\Console\Commands;

use App\Actions\OAuth\ProvisionMobileOAuthClientAction;
use Illuminate\Console\Command;
use Laravel\Passport\Client;

/**
 * (Re)provisions the public OAuth2 client the Snipe-IT mobile app needs to
 * log in. Intended for disaster recovery: after a database rebuild the
 * oauth_clients table is empty and no mobile app user can authenticate until
 * this client exists again.
 *
 * Safe to run repeatedly. Use --force only when you intentionally want a brand
 * new client ID (existing authorized tokens stop working and the mobile app's
 * stored client ID must be updated to match).
 */
class ProvisionMobileOAuthClient extends Command
{
    protected $signature = 'snipeit:oauth:mobile-client
        {--force : Delete any existing mobile client first (issues a NEW client ID)}';

    protected $description = 'Idempotently create or restore the public OAuth client used by the Snipe-IT mobile app to log in';

    public function handle(): int
    {
        if ($this->option('force')) {
            $deleted = Client::query()
                ->where('redirect', ProvisionMobileOAuthClientAction::REDIRECT)
                ->delete();

            if ($deleted > 0) {
                $this->warn("Deleted {$deleted} existing mobile client(s). A new client ID will be issued — update the OAuth Client ID in the mobile app.");
            }
        }

        $result = ProvisionMobileOAuthClientAction::run();

        /** @var \Laravel\Passport\Client $client */
        $client = $result['client'];
        $status = $result['status'];

        $message = match ($status) {
            'created' => 'Mobile app OAuth client created.',
            'unrevoked' => 'Mobile app OAuth client was revoked — has been restored.',
            'normalized' => 'Mobile app OAuth client was misconfigured — has been normalized to a public client.',
            default => 'Mobile app OAuth client is already present and active.',
        };

        $this->info($message);
        $this->line("  client_id : {$client->id}");
        $this->line('  name      : '.ProvisionMobileOAuthClientAction::NAME);
        $this->line('  redirect  : '.ProvisionMobileOAuthClientAction::REDIRECT);
        $this->line('  public    : '.($client->confidential() ? 'no (confidential)' : 'yes (empty secret, PKCE)'));
        $this->line('  revoked   : '.((bool) $client->revoked ? 'yes' : 'no'));

        if ($status === 'created' || $status === 'unrevoked') {
            $this->newLine();
            $this->warn('If the mobile app shows an "invalid_client" error, enter the client_id above as the OAuth Client ID on the app login screen and re-authorize.');
        }

        return self::SUCCESS;
    }
}
