<?php

namespace App\Http\Middleware;

use App\Services\ThirdParty\ProviderClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifyWebhookSignature
{
    public function __construct(private readonly ProviderClient $client) {}

    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->header('X-Webhook-Signature');

        if (empty($signature)) {
            Log::warning('webhook.signature_missing', [
                'ip'         => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
            abort(403, 'Missing webhook signature.');
        }

        $rawPayload = $request->getContent();

        if (! $this->client->verifyWebhookSignature($rawPayload, $signature)) {
            Log::warning('webhook.signature_invalid', [
                'ip'         => $request->ip(),
                'user_agent' => $request->userAgent(),
                'event_type' => json_decode($rawPayload, true)['event'] ?? 'unknown',
            ]);
            abort(403, 'Invalid webhook signature.');
        }

        return $next($request);
    }
}
