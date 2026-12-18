<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\StripeConnectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class StripeConnectOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_coach_receives_the_stripe_connect_onboarding_link(): void
    {
        $coach = $this->userWithRole('Intervenant', 'intervenant');
        $this->mock(StripeConnectService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createOnboardingLink')->once()->andReturn([
                'url' => 'https://connect.stripe.test/onboarding',
                'stripe_account_id' => 'acct_connect_test',
            ]);
        });
        Sanctum::actingAs($coach);

        $this->postJson('/api/stripe/connect/onboarding')
            ->assertOk()
            ->assertJsonPath('url', 'https://connect.stripe.test/onboarding');
    }

    public function test_stripe_failure_returns_a_french_actionable_error_instead_of_server_error(): void
    {
        config(['services.stripe.secret' => 'sk_test_configured']);
        $coach = $this->userWithRole('Intervenant', 'intervenant');
        $this->mock(StripeConnectService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createOnboardingLink')->once()->andThrow(
                new RuntimeException('You can only create new accounts if you have signed up for Connect')
            );
        });
        Sanctum::actingAs($coach);

        $this->postJson('/api/stripe/connect/onboarding')
            ->assertStatus(503)
            ->assertJsonPath('message', 'Stripe Connect doit être activé sur le compte plateforme GotFit.');
    }

    public function test_client_cannot_start_coach_onboarding(): void
    {
        $client = $this->userWithRole('Client', 'client');
        Sanctum::actingAs($client);

        $this->postJson('/api/stripe/connect/onboarding')->assertForbidden();
    }

    private function userWithRole(string $name, string $slug): User
    {
        $role = Role::create(['name' => $name, 'slug' => $slug, 'is_active' => true]);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
