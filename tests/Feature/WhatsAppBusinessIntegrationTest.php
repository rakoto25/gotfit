<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppBusinessIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_can_verify_the_webhook_with_the_configured_token(): void
    {
        Config::set('services.whatsapp.verify_token', 'verify-me');

        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_challenge=123456&hub_verify_token=verify-me')
            ->assertOk()
            ->assertSeeText('123456');

        $this->get('/api/webhooks/whatsapp?hub_mode=subscribe&hub_challenge=123456&hub_verify_token=wrong')
            ->assertForbidden();
    }

    public function test_signed_webhook_payload_is_encrypted_and_deduplicated(): void
    {
        Config::set('services.whatsapp.app_secret', 'meta-app-secret');
        $payload = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => 'waba-1', 'changes' => []]],
        ], JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $payload, 'meta-app-secret');

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->call(
                'POST',
                '/api/webhooks/whatsapp',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_X_HUB_SIGNATURE_256' => $signature,
                ],
                $payload
            )->assertOk();
        }

        $this->assertDatabaseCount('whatsapp_webhook_events', 1);
        $this->assertDatabaseMissing('whatsapp_webhook_events', ['payload' => $payload]);
    }

    public function test_admin_can_send_the_meta_hello_world_template(): void
    {
        Config::set('services.whatsapp.enabled', true);
        Config::set('services.whatsapp.graph_version', 'v27.0');
        Config::set('services.whatsapp.phone_number_id', 'phone-id-123');
        Config::set('services.whatsapp.access_token', 'secret-access-token');
        Config::set('services.whatsapp.verify_token', 'verify-me');
        Config::set('services.whatsapp.app_secret', 'meta-app-secret');

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.test']],
            ]),
        ]);
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/admin/whatsapp/test', [
            'recipient' => '+33 6 12 34 56 78',
            'mode' => 'template',
            'template' => 'hello_world',
            'language' => 'en_US',
        ])->assertOk()->assertJsonPath('provider_response.messages.0.id', 'wamid.test');

        Http::assertSent(fn ($request): bool => $request->url() === 'https://graph.facebook.com/v27.0/phone-id-123/messages'
            && $request->hasHeader('Authorization', 'Bearer secret-access-token')
            && $request['messaging_product'] === 'whatsapp'
            && $request['to'] === '33612345678'
            && $request['template']['name'] === 'hello_world'
        );
    }

    public function test_public_config_exposes_only_the_support_contact(): void
    {
        Config::set('services.whatsapp.enabled', true);
        Config::set('services.whatsapp.support_phone', '+33612345678');
        Config::set('services.whatsapp.support_message', 'Bonjour GotFit');
        Config::set('services.whatsapp.access_token', 'never-public');
        Config::set('services.whatsapp.app_secret', 'never-public-either');

        $this->getJson('/api/public-config')
            ->assertOk()
            ->assertJson([
                'whatsapp_enabled' => true,
                'whatsapp_support_phone' => '+33612345678',
                'whatsapp_support_message' => 'Bonjour GotFit',
            ])
            ->assertJsonMissing(['whatsapp_access_token' => 'never-public'])
            ->assertJsonMissing(['whatsapp_app_secret' => 'never-public-either']);
    }

    private function admin(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin', 'is_active' => true]
        );
        $admin = User::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
