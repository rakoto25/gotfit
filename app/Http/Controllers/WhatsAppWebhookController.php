<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsAppBusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));
        $providedToken = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $configuredToken = (string) config('services.whatsapp.verify_token');

        abort_unless(
            $mode === 'subscribe'
            && $configuredToken !== ''
            && hash_equals($configuredToken, $providedToken),
            403,
            'Vérification WhatsApp refusée.'
        );

        return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, WhatsAppBusinessService $whatsApp): JsonResponse
    {
        $rawPayload = $request->getContent();
        abort_unless(
            $whatsApp->signatureIsValid($rawPayload, $request->header('X-Hub-Signature-256')),
            401,
            'Signature WhatsApp invalide.'
        );

        $payload = $request->json()->all();
        $hash = hash('sha256', $rawPayload);

        WhatsAppWebhookEvent::query()->firstOrCreate(
            ['event_hash' => $hash],
            [
                'object_type' => is_string($payload['object'] ?? null) ? $payload['object'] : null,
                'payload' => $payload,
                'received_at' => now(),
            ]
        );

        Log::info('Événement webhook WhatsApp reçu.', [
            'event_hash' => $hash,
            'object' => $payload['object'] ?? null,
            'entry_count' => is_array($payload['entry'] ?? null) ? count($payload['entry']) : 0,
        ]);

        return response()->json(['received' => true]);
    }
}
