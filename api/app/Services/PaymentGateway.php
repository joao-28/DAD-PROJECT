<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Thin client for the external payment gateway described in Annex A.
 *
 * When PAYMENT_GATEWAY_URL is not configured the gateway is simulated
 * locally: references with the documented failure prefixes are rejected and
 * every other reference succeeds. This keeps the platform fully usable in the
 * lab and in the cluster while the real gateway endpoint is unavailable.
 */
class PaymentGateway
{
    /**
     * Maximum value in EUR accepted by each payment method (Annex A).
     *
     * @var array<string, int>
     */
    private const LIMITS = [
        'MBWAY' => 5,
        'PAYPAL' => 10,
        'IBAN' => 50,
        'MB' => 20,
        'VISA' => 30,
    ];

    /**
     * @return array{success: bool, external_id: string|null, message: string|null}
     */
    public function process(string $operation, string $type, string $reference, int $value): array
    {
        $limit = self::LIMITS[$type] ?? 99;

        if ($value > $limit) {
            return [
                'success' => false,
                'external_id' => null,
                'message' => "The {$type} gateway only accepts values up to {$limit} EUR.",
            ];
        }

        if ($this->isForcedFailure($type, $reference)) {
            return [
                'success' => false,
                'external_id' => null,
                'message' => 'The payment gateway rejected this reference.',
            ];
        }

        $url = config('services.gateway.url');

        if (is_string($url) && $url !== '') {
            return $this->callGateway($url, $operation, $type, $reference, $value);
        }

        return [
            'success' => true,
            'external_id' => (string) Str::uuid(),
            'message' => null,
        ];
    }

    /**
     * @return array{success: bool, external_id: string|null, message: string|null}
     */
    private function callGateway(string $url, string $operation, string $type, string $reference, int $value): array
    {
        try {
            $response = Http::timeout((int) config('services.gateway.timeout', 10))
                ->acceptJson()
                ->post($url, [
                    'operation' => $operation,
                    'type' => $type,
                    'reference' => $reference,
                    'value' => $value,
                ]);
        } catch (Throwable) {
            return [
                'success' => false,
                'external_id' => null,
                'message' => 'The payment gateway is unavailable.',
            ];
        }

        if ($response->successful()) {
            return [
                'success' => true,
                'external_id' => (string) ($response->json('id') ?? Str::uuid()),
                'message' => null,
            ];
        }

        return [
            'success' => false,
            'external_id' => null,
            'message' => (string) ($response->json('message') ?? 'The payment gateway rejected the transaction.'),
        ];
    }

    private function isForcedFailure(string $type, string $reference): bool
    {
        return match ($type) {
            'MBWAY' => str_starts_with($reference, '90'),
            'PAYPAL' => str_starts_with(strtolower($reference), 'xx'),
            'IBAN' => str_starts_with($reference, 'XX'),
            'MB' => str_starts_with($reference, '9'),
            'VISA' => str_starts_with($reference, '40'),
            default => false,
        };
    }
}
