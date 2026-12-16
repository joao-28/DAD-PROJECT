<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client for the external payment gateway described in Annex A.
 *
 * Deposits are POSTed to /api/payments and withdrawals to /api/withdraws with
 * the shared payload {type, reference, value}. The gateway owns the test-only
 * rejection rules, so the platform only relays its answer to the caller.
 */
class PaymentGateway
{
    /**
     * @return array{success: bool, external_id: string|null, message: string|null}
     */
    public function process(string $operation, string $type, string $reference, int $value): array
    {
        $baseUrl = rtrim((string) config('services.payments.base_url'), '/');
        $endpoint = $operation === 'withdraw' ? '/api/withdraws' : '/api/payments';

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout((int) config('services.payments.timeout', 10))
                ->post($baseUrl.$endpoint, [
                    'type' => $type,
                    'reference' => $reference,
                    'value' => $value,
                ]);
        } catch (ConnectionException) {
            return $this->failure('Não foi possível contactar o gateway de pagamentos.');
        } catch (\Throwable) {
            return $this->failure('Não foi possível contactar o gateway de pagamentos.');
        }

        if ($response->successful()) {
            return [
                'success' => true,
                'external_id' => $this->externalId($response),
                'message' => null,
            ];
        }

        return $this->failure($this->errorMessage($response));
    }

    private function externalId(Response $response): ?string
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            return null;
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        foreach (['id', 'external_id', 'transaction_id', 'reference'] as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && (string) $data[$key] !== '') {
                return (string) $data[$key];
            }
        }

        return null;
    }

    private function errorMessage(Response $response): string
    {
        $payload = $response->json();

        if (is_array($payload)) {
            $errors = $payload['errors'] ?? null;

            if (is_array($errors) && $errors !== []) {
                $first = collect($errors)->flatten()->first();

                if (is_string($first) && $first !== '') {
                    return $first;
                }
            }

            foreach (['message', 'error', 'detail'] as $key) {
                if (isset($payload[$key]) && is_string($payload[$key]) && $payload[$key] !== '') {
                    return $payload[$key];
                }
            }
        }

        if ($response->status() === 422) {
            return 'O gateway de pagamentos rejeitou o pedido.';
        }

        return 'O gateway de pagamentos devolveu um erro ('.$response->status().').';
    }

    /**
     * @return array{success: false, external_id: null, message: string}
     */
    private function failure(string $message): array
    {
        return [
            'success' => false,
            'external_id' => null,
            'message' => $message,
        ];
    }
}
