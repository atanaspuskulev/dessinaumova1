<?php

namespace App\Http\Services\Payment\Gateway\Factory;

use App\Http\Services\Payment\Gateway\AbstractPaymentGateway;
use App\Http\Services\Payment\Interface\PaymentGatewayInterface;
use RuntimeException;
use Illuminate\Support\Facades\Http;

class PaypalFactory extends AbstractPaymentGateway implements PaymentGatewayInterface
{
    private bool $isSandbox = true;

    public function make(): PaymentGatewayInterface
    {
        $this->isSandbox = config('paypal.mode') === 'sandbox';
        return $this;
    }

    public function getAuthToken(bool $refreshToken = false): string
    {
        $clientId = $this->isSandbox ? config('paypal.sandbox.client_id') : config('paypal.live.client_id');
        $clientSecret = $this->isSandbox ? config('paypal.sandbox.client_secret') : config('paypal.live.client_secret');
        $authApiUrl = $this->isSandbox ? config('paypal.sandbox.access_token_url') : config('paypal.live.access_token_url');
        $baseAuth = base64_encode($clientId . ':' . $clientSecret);

        $response = Http::withHeaders([
            'Authorization' => 'Basic ' . $baseAuth,
            'Content-Type' => 'application/x-www-form-urlencoded'
        ])
        ->asForm()
        ->post($authApiUrl, [
            'grant_type' => 'client_credentials'
        ]);

        if($response->failed()) {
            $responseBody = $response->json();
            throw new RuntimeException(
                sprintf(
                    'Failed to generate Access Token: %s; %s',
                    $responseBody['error'] ?? $response->status(), $responseBody['error_description'] ?? 'Unknown error'
                )
            );
        }

        $authResponse = $response->json();

        if (empty($authResponse['access_token'])) {
            throw new RuntimeException('PayPal authentication returned no access token.');
        }

        return $authResponse['access_token'];
    }

    public function createOrder(array $orderInfo, #[\SensitiveParameter] string|null $accessToken = null)
    {
        $paypalApi = $this->isSandbox ? config('paypal.sandbox.paypal_api_url') : config('paypal.live.paypal_api_url');

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $accessToken
            ])->post($paypalApi . '/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => $orderInfo['purchase_units']
            ]);

            if ($response->successful()) {
                return $response->json();
            }

            throw new \RuntimeException('Failed to create Order (' . $response->status() . '): ' . $response->body());
        } catch(\Exception $e) {
            throw $e;
        }
    }

    public function captureAndPay(array $data, string|null $accessToken = null)
    {
        $paypalApi = $this->isSandbox ? config('paypal.sandbox.paypal_api_url') : config('paypal.live.paypal_api_url');

        try {
            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'Prefer' => 'return=representation',
                ])->withBody('{}', 'application/json')->post($paypalApi . '/orders/' . $data['orderId'] . '/capture');

            if ($response->successful()) {
                return $response->json();
            }

            throw new \RuntimeException('Failed to capture payment for Order (' . $response->status() . '): ' . $response->body());
        } catch(\Exception $e) {
            throw $e;
        }
    }
}
