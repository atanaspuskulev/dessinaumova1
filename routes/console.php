<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('paypal:check', function () {
    $mode = config('paypal.mode');
    if (!in_array($mode, ['live', 'sandbox'], true)) {
        $this->error('Invalid PAYPAL_MODE');
        return 1;
    }

    $this->line("PayPal mode = $mode");
    $base = $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    $settings = config("paypal.$mode");
    foreach (['client_id', 'client_secret'] as $key) {
        if (blank($settings[$key] ?? null)) {
            $this->error("Missing paypal.$mode.$key");
            return 1;
        }
    }

    if ($mode === 'live' && $settings['client_id'] === config('paypal.sandbox.client_id')) {
        $this->error('Live and sandbox client IDs match. Check the Live app credentials.');
        return 1;
    }

    if ($settings['access_token_url'] !== "$base/v1/oauth2/token"
        || $settings['paypal_api_url'] !== "$base/v2/checkout") {
        $this->error('Check the token and checkout URLs for the selected mode.');
        return 1;
    }

    try {
        app(\App\Http\Services\OrderService::class)->getPaymentGateway('paypal')->getAuthToken();
    } catch (\Illuminate\Http\Client\ConnectionException $e) {
        preg_match('/cURL error [0-9]+/', $e->getMessage(), $matches);
        $this->error($matches[0] ?? 'Connection to PayPal failed.');
        return 1;
    } catch (RuntimeException $e) {
        $this->error(str_contains($e->getMessage(), 'invalid_client')
            ? 'PayPal rejected the credentials (invalid_client).'
            : 'PayPal authentication failed.');
        return 1;
    }

    $this->info('PayPal authentication succeeded. No order created.');
    return 0;
})->purpose('Verify PayPal configuration and authentication without creating an order');
