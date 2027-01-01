<?php

namespace App\Http\Services\Payment;

use Illuminate\Support\Facades\Log;

class PaymentService
{
    public function getPaypalClientId(): ?string
    {
        $mode = config('paypal.mode');
        if (!in_array($mode, ['sandbox', 'live'], true)) {
            Log::error('Invalid PAYPAL_MODE. Expected sandbox or live.');
            return null;
        }

        foreach (['client_id', 'client_secret', 'access_token_url', 'paypal_api_url'] as $key) {
            if (blank(config("paypal.$mode.$key"))) {
                Log::error('Missing PayPal configuration', ['key' => "paypal.$mode.$key"]);
                return null;
            }
        }

        if ($mode === 'live' && config('paypal.live.client_id') === config('paypal.sandbox.client_id')) {
            Log::error('PayPal live and sandbox client IDs are identical. Configure separate Live app credentials.');
            return null;
        }

        return config("paypal.$mode.client_id");
    }
}
