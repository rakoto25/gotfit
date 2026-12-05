<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class PublicConfigController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'stripe_publishable_key' => config('services.stripe.key'),
            'turnstile_enabled' => (bool) config('services.turnstile.enabled', false),
            'turnstile_site_key' => config('services.turnstile.enabled', false) ? config('services.turnstile.site_key') : null,
            'google_client_id' => config('services.google.client_id'),
            'google_web_client_id' => config('services.google.client_id'),
            'google_android_client_id' => config('services.google.android_client_id'),
            'google_ios_client_id' => config('services.google.ios_client_id'),
            'whatsapp_enabled' => (bool) config('services.whatsapp.enabled', false),
            'whatsapp_support_phone' => config('services.whatsapp.enabled')
                ? config('services.whatsapp.support_phone')
                : null,
            'whatsapp_support_message' => config('services.whatsapp.enabled')
                ? config('services.whatsapp.support_message')
                : null,
        ])->setPublic()->setMaxAge(300);
    }
}
