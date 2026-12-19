<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ShiprocketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiprocketWebhookController extends Controller
{
    public function handle(Request $request, ShiprocketService $shiprocket): JsonResponse
    {
        $expectedToken = (string) ($shiprocket->getConfig()['webhook_token'] ?? '');
        if ($expectedToken !== '') {
            $provided = (string) ($request->header('x-api-key') ?: $request->header('X-Shiprocket-Token') ?: $request->query('token', ''));
            if (! hash_equals($expectedToken, $provided)) {
                return response()->json(['success' => false, 'message' => 'Invalid Shiprocket webhook token.'], 401);
            }
        }

        $shipment = $shiprocket->handleWebhookPayload($request->all());

        return response()->json([
            'success' => true,
            'matched' => $shipment !== null,
            'shipment_number' => $shipment?->shipment_number,
            'status' => $shipment?->status->value,
        ]);
    }
}
