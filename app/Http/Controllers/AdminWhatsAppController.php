<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsAppBusinessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AdminWhatsAppController extends Controller
{
    public function status(WhatsAppBusinessService $whatsApp): JsonResponse
    {
        $lastEvent = WhatsAppWebhookEvent::query()->latest('received_at')->first();

        return response()->json([
            'enabled' => $whatsApp->enabled(),
            'configured' => $whatsApp->configured(),
            'webhook_url' => $whatsApp->webhookUrl(),
            'event_count' => WhatsAppWebhookEvent::query()->count(),
            'last_event_at' => $lastEvent?->received_at?->toIso8601String(),
        ]);
    }

    public function test(Request $request, WhatsAppBusinessService $whatsApp): JsonResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:30'],
            'mode' => ['sometimes', 'in:template,text'],
            'template' => ['nullable', 'string', 'max:512'],
            'language' => ['nullable', 'string', 'max:16'],
            'message' => ['nullable', 'string', 'max:4096'],
        ]);

        try {
            $mode = $data['mode'] ?? 'template';
            $result = $mode === 'text'
                ? $whatsApp->sendText($data['recipient'], $data['message'] ?? 'Message de test GotFit')
                : $whatsApp->sendTemplate(
                    $data['recipient'],
                    $data['template'] ?? 'hello_world',
                    $data['language'] ?? 'en_US'
                );
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Échec de l’envoi WhatsApp.',
                'error' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'message' => 'Message WhatsApp accepté par Meta.',
            'provider_response' => $result,
        ]);
    }
}
