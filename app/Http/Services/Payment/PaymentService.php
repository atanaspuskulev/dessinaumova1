<?php

namespace App\Http\Services\Payment;

class PaymentService
{
    public function getPaypalClientId(): ?string
    {
        $mode = config('paypal.mode');
        if (!in_array($mode, ['sandbox', 'live'], true)) {
            return null;
        }

        foreach (['client_id', 'client_secret', 'access_token_url', 'paypal_api_url'] as $key) {
            if (blank(config("paypal.$mode.$key"))) {
                return null;
            }
        }

        return config("paypal.$mode.client_id");
    }
}
