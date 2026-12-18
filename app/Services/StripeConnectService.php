<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

class StripeConnectService
{
    public function createOnboardingLink(User $user): array
    {
        $client = $this->client();
        $accountId = $this->validAccountId($client, $user);

        if (! $accountId) {
            $account = $client->accounts->create([
                'type' => 'express',
                'email' => $user->email,
                'country' => config('services.stripe.connect_country', 'FR'),
                'capabilities' => [
                    'card_payments' => ['requested' => true],
                    'transfers' => ['requested' => true],
                ],
                'metadata' => [
                    'user_id' => $user->id,
                    'platform' => 'gotfit',
                ],
            ]);
            $accountId = $account->id;

            $user->forceFill([
                'stripe_account_id' => $accountId,
                'stripe_onboarding_completed' => false,
            ])->save();
        }

        $frontendUrl = rtrim((string) config('services.stripe.frontend_url', 'https://gotfit.tech'), '/');
        $accountLink = $client->accountLinks->create([
            'account' => $accountId,
            'refresh_url' => $frontendUrl.'/profile?stripe=refresh',
            'return_url' => $frontendUrl.'/profile?stripe=success',
            'type' => 'account_onboarding',
        ]);

        return ['url' => $accountLink->url, 'stripe_account_id' => $accountId];
    }

    public function status(User $user): array
    {
        if (! $user->stripe_account_id) {
            return ['connected' => false, 'onboarding_completed' => false];
        }

        $client = $this->client();

        try {
            $account = $client->accounts->retrieve($user->stripe_account_id, []);
        } catch (InvalidRequestException $exception) {
            if (! $this->isMissingAccount($exception)) {
                throw $exception;
            }

            $user->forceFill([
                'stripe_account_id' => null,
                'stripe_onboarding_completed' => false,
            ])->save();

            return ['connected' => false, 'onboarding_completed' => false];
        }

        $completed = (bool) ($account->charges_enabled && $account->payouts_enabled);
        $user->forceFill(['stripe_onboarding_completed' => $completed])->save();

        return [
            'connected' => true,
            'onboarding_completed' => $completed,
            'charges_enabled' => (bool) $account->charges_enabled,
            'payouts_enabled' => (bool) $account->payouts_enabled,
            'stripe_account_id' => $account->id,
        ];
    }

    private function validAccountId(StripeClient $client, User $user): ?string
    {
        if (! $user->stripe_account_id) {
            return null;
        }

        try {
            $client->accounts->retrieve($user->stripe_account_id, []);

            return $user->stripe_account_id;
        } catch (InvalidRequestException $exception) {
            if (! $this->isMissingAccount($exception)) {
                throw $exception;
            }

            // Un identifiant créé en mode test n’existe pas en mode live (et inversement).
            // Dans ce cas, on repart proprement avec un compte du mode Stripe courant.
            $user->forceFill([
                'stripe_account_id' => null,
                'stripe_onboarding_completed' => false,
            ])->save();

            return null;
        }
    }

    private function client(): StripeClient
    {
        $secret = trim((string) config('services.stripe.secret'));
        if ($secret === '') {
            throw new RuntimeException('La clé secrète Stripe est absente.');
        }

        return new StripeClient($secret);
    }

    private function isMissingAccount(InvalidRequestException $exception): bool
    {
        return $exception->getStripeCode() === 'resource_missing'
            || str_contains(strtolower($exception->getMessage()), 'no such account');
    }
}
