<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use App\Mail\OrderCompletedToBuyer;
use App\Mail\OrderCreatedToSeller;
use App\Models\Orders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'checkout',
            'database.connections.checkout' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'mail.to_admin_email' => 'shop@example.com',
            'paypal.mode' => 'sandbox',
            'paypal.sandbox' => [
                'client_id' => 'test', 'client_secret' => 'secret',
                'access_token_url' => 'https://example.com/token',
                'paypal_api_url' => 'https://example.com/v2/checkout',
            ],
        ]);
        DB::statement('CREATE TABLE orders (id INTEGER PRIMARY KEY, order_id, order_num, status, amount, currency,
            payer_country, payer_city, payer_zip, payer_address, payer_name, payer_email, payer_phone, additional_information,
            delivery_method, payment_method, confirmed_at, created_at, updated_at)');
        DB::statement('CREATE TABLE orders_items (id INTEGER PRIMARY KEY, order_id, product_id, quantity, price, currency)');
        DB::statement('CREATE TABLE products (id INTEGER PRIMARY KEY, title, price, has_qty, "order", category_id, deleted_at)');
        DB::statement("INSERT INTO products VALUES (1, 'Print', 10.25, 1, 1, NULL, NULL)");
        Mail::fake();
        Storage::fake('invoices');
        Http::preventStrayRequests();
        $this->withSession(['cart' => [['product_id' => 1, 'quantity' => 2, 'real_price' => 20.50]]])
            ->post(route('front.order_create'), [
                'payer_country' => 'BG', 'payer_city' => 'Sofia', 'payer_zip' => '1000',
                'payer_address' => 'Test', 'payer_name' => 'Buyer', 'payer_email' => 'buyer@example.com',
                'payer_phone' => '+359888123456',
            ])->assertRedirect(route('front.payment_and_delivery'));
        $this->post(route('front.payment_and_delivery'), ['order_by' => 'econt'])->assertRedirect();
        $this->assertPendingWithoutNotifications();
    }

    private function assertPendingWithoutNotifications(): void
    {
        $this->assertSame('Pending', Orders::first()->status);
        Mail::assertNothingSent();
        $this->assertSame([], Storage::disk('invoices')->allFiles());
    }

    private function assertCompleted(): void
    {
        $this->assertSame('Completed', Orders::first()->status);
        $this->assertCount(1, Storage::disk('invoices')->allFiles());
        Mail::assertSent(OrderCreatedToSeller::class, 1);
        Mail::assertSent(OrderCompletedToBuyer::class, function ($mail) {
            $this->assertCount(1, $mail->attachments());
            return file_get_contents($mail->invoice['filepath'], false, null, 0, 4) === '%PDF';
        });
        Mail::assertSentCount(2);
    }

    public function test_cod_completes_at_selection(): void
    {
        $this->post(route('front.payment_method_choose'), ['payment_method' => 'cod'])
            ->assertRedirect(route('front.order_completed'));
        $this->assertCompleted();
    }

    public function test_missing_credentials_do_not_request_paypal(): void
    {
        config(['paypal.sandbox.client_id' => '']);
        $this->post(route('front.payment_method_choose'), ['payment_method' => 'paypal']);
        $this->postJson(route('front.payment.api.order.create'))->assertUnprocessable();
        Http::assertNothingSent();
        $this->assertPendingWithoutNotifications();
    }

    public function test_live_auth_failure_stops_before_order_creation(): void
    {
        config([
            'paypal.mode' => 'live',
            'paypal.live' => array_replace(config('paypal.sandbox'), ['client_id' => 'live-test-id']),
        ]);
        Http::fake(['*/token' => Http::response(['error' => 'invalid_client'], 401)]);
        $this->post(route('front.payment_method_choose'), ['payment_method' => 'paypal']);
        $this->postJson(route('front.payment.api.order.create'))
            ->assertStatus(502)->assertJson(['code' => 'PAYPAL_AUTH'])->assertJsonStructure(['request_id']);
        Http::assertSentCount(1);
        $this->assertPendingWithoutNotifications();
    }

    public function test_empty_json_object_reaches_gateway_and_unexpected_failure_returns_safe_json(): void
    {
        $this->post(route('front.payment_method_choose'), ['payment_method' => 'paypal']);
        Http::fake([
            '*/token' => Http::response(['access_token' => 'token']),
            '*/orders' => static function () {
                throw new \Error('Internal details');
            },
        ]);

        $this->call('POST', '/cart/payment/paypal/create-order', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], '{}')->assertStatus(500)
            ->assertHeader('X-Checkout-Stage', 'PAYPAL_CREATE')
            ->assertHeader('X-Checkout-Request-Id')
            ->assertJson(['code' => 'PAYPAL_CREATE'])
            ->assertJsonStructure(['request_id'])
            ->assertDontSee('Internal details');
        $this->assertPendingWithoutNotifications();
    }

    public function test_only_completed_capture_sends_mail(): void
    {
        $amount = ['value' => '20.50', 'currency_code' => 'EUR'];
        $result = fn ($status) => ['id' => 'PP123', 'status' => 'COMPLETED', 'purchase_units' => [
            ['payments' => ['captures' => [['status' => $status, 'amount' => $amount]]]],
        ]];
        Http::fake([
            '*/token' => Http::response(['access_token' => 'token']),
            '*/orders' => Http::sequence()->push([])->push(['id' => 'PP123']),
            '*/orders/PP123/capture' => Http::sequence()->push($result('PENDING'))->push($result('COMPLETED')),
        ]);
        $this->post(route('front.payment_method_choose'), ['payment_method' => 'paypal'])->assertRedirect();
        $this->assertPendingWithoutNotifications();
        $create = route('front.payment.api.order.create');
        $this->postJson($create)->assertStatus(502)->assertJson(['code' => 'PAYPAL_CREATE']);
        $this->postJson($create)->assertOk()->assertJson(['id' => 'PP123']);
        Http::assertSent(fn ($request) => ($request['purchase_units'][0]['amount'] ?? null) == $amount);
        $this->assertPendingWithoutNotifications();
        $capture = route('front.payment.api.order.update');
        $this->postJson($capture, ['orderId' => 'wrong'])->assertUnprocessable();
        $this->postJson($capture, ['orderId' => 'PP123'])->assertUnprocessable();
        $this->assertPendingWithoutNotifications();
        $this->postJson($capture, ['orderId' => 'PP123'])->assertOk()->assertSessionMissing('myOrder');
        $this->assertCompleted();
    }
}
