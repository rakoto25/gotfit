<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsAppBusinessService
{
    public function enabled(): bool
    {
        return (bool) config('services.whatsapp.enabled', false);
    }

    public function configured(): bool
    {
        return filled(config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.access_token'))
            && filled(config('services.whatsapp.verify_token'))
            && filled(config('services.whatsapp.app_secret'));
    }

    /** @return array<string, mixed> */
    public function sendText(string $recipient, string $body): array
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizePhone($recipient),
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $body,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    public function sendTemplate(
        string $recipient,
        string $template = 'hello_world',
        string $language = 'en_US'
    ): array {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizePhone($recipient),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
            ],
        ]);
    }

    public function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/webhooks/whatsapp';
    }

    public function signatureIsValid(string $payload, ?string $signature): bool
    {
        $secret = (string) config('services.whatsapp.app_secret');
        if ($secret === '' || ! is_string($signature) || ! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withToken((string) config('services.whatsapp.access_token'))
            ->timeout(15)
            ->retry(2, 250);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function send(array $payload): array
    {
        if (! $this->enabled()) {
            throw new RuntimeException('WhatsApp Business est désactivé.');
        }

        if (! $this->configured()) {
            throw new RuntimeException('La configuration WhatsApp Business est incomplète.');
        }

        $version = trim((string) config('services.whatsapp.graph_version', 'v27.0'));
        $version = str_starts_with($version, 'v') ? $version : 'v'.$version;
        $phoneNumberId = rawurlencode((string) config('services.whatsapp.phone_number_id'));
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

        return $this->client()->post($url, $payload)->throw()->json();
    }

    private function normalizePhone(string $phone): string
    {
        $normalized = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($normalized) < 8 || strlen($normalized) > 15) {
            throw new RuntimeException('Le numéro WhatsApp doit être au format international.');
        }

        return $normalized;
    }
}
