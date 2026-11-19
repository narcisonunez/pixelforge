<?php

namespace App\Http\Controllers\Webhooks;

use App\Generations\WebhookProcessor;
use App\Http\Controllers\Controller;
use App\Pixelforge\WebhookSignature;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookSignature $signature, WebhookProcessor $processor): Response
    {
        $payload = $request->getContent();

        if (! $signature->isValid($payload, $request->header('Pixelforge-Signature'))) {
            Log::warning('Rejected a Pixelforge webhook with an invalid signature.', [
                'event' => $request->header('Pixelforge-Event-Id'),
                'attempt' => $request->header('Pixelforge-Delivery-Attempt'),
            ]);

            return response('Invalid signature.', 400);
        }

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            return response('Malformed event.', 400);
        }

        $processor->handle($event);

        return response()->noContent();
    }
}
