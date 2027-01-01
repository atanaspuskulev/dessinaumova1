<?php

namespace Tests\Feature;

use App\Http\Services\Payment\PaymentService;
use Tests\TestCase;

class PaypalConfigTest extends TestCase
{
    public function test_production_uses_live_credentials_and_default_endpoints(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['PAYPAL_MODE'] = 'live';
            $_SERVER['PAYPAL_LIVE_CLIENT_ID'] = 'live-test-id';
            $_SERVER['PAYPAL_LIVE_CLIENT_SECRET'] = 'live-test-secret';
            $_SERVER['PAYPAL_LIVE_TOKEN_URL'] = '';
            $_SERVER['PAYPAL_LIVE_REST_CHECKOUT_URL'] = '';
            config(['paypal' => require config_path('paypal.php')]);
        } finally {
            $_SERVER = $server;
        }

        $this->assertSame('live', config('paypal.mode'));
        $this->assertSame('https://api-m.paypal.com/v1/oauth2/token', config('paypal.live.access_token_url'));
        $this->assertSame('https://api-m.paypal.com/v2/checkout', config('paypal.live.paypal_api_url'));
        $service = app(PaymentService::class);
        $this->assertSame('live-test-id', $service->getPaypalClientId());

        config(['paypal.sandbox.client_id' => 'live-test-id']);
        $this->assertNull($service->getPaypalClientId());

        config(['paypal.sandbox.client_id' => 'sandbox-test-id', 'paypal.live.client_secret' => '']);
        $this->assertNull($service->getPaypalClientId());
        config(['paypal.live.client_secret' => 'live-test-secret', 'paypal.mode' => 'unknown']);
        $this->assertNull($service->getPaypalClientId());
    }
}
