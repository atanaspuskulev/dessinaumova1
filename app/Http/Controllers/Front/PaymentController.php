<?php

declare(strict_types=1);

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Http\Enums\DeliveryMethodEnum;
use App\Http\Enums\OrderEnum;
use App\Http\Services\OrderService;
use App\Http\Services\Payment\PaymentService;
use App\Models\Orders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly OrderService $orderService
    )
    {
    }

    public function paymentChoose(Request $request)
    {
        $order = Orders::with('items')->find((int) session()->get('myOrder'));

        if(empty($order) || $order->status !== OrderEnum::PENDING->value || $order->items->isEmpty()) {
            return redirect()->route('front.index');
        }

        if($request->isMethod('POST')) {
            $deliveryMethod = DeliveryMethodEnum::tryFrom((string) $request->get('order_by'));

            if($deliveryMethod === null) {
                return redirect()->back();
            }

            $order->update(['delivery_method' => $deliveryMethod->value]);
            session()->put('delivery_method', $deliveryMethod->value);

            return redirect()->route('front.payment_method_choose');
        }

        $deliveryMethod = session('delivery_method', $order->delivery_method);

        $payerCountry = array_values(
            array_filter(trans('countries'), static fn($country) => $country['short_name'] === $order->payer_country)
        )[0] ?? null;

        $addressArray = [
            trans('cart.payer_country') => $payerCountry['name'],
            trans('cart.payer_zip') => $order['payer_zip'],
            trans('cart.payer_city') => $order['payer_city'],
            trans('cart.payer_address') => $order['payer_address'],
            trans('cart.payer_name') => $order['payer_name'],
            trans('cart.payer_email') => $order['payer_email'],
            trans('cart.payer_phone') => $order['payer_phone'],
            trans('cart.information') => $order['additional_information'] ?? 'N/A',
        ];

        return view('front.checkout.payment-and-delivery', compact('addressArray', 'order', 'deliveryMethod'));
    }

    public function paymentMethodChoose(Request $request)
    {
        $order = Orders::with('items')->find((int) session()->get('myOrder'));

        if(empty($order) || $order->status !== OrderEnum::PENDING->value || $order->items->isEmpty() || !session()->has('delivery_method')) {
            return redirect()->route('front.index');
        }

        if($request->isMethod('POST')) {
            $request->validate(['payment_method' => 'required|in:cod,paypal']);

            $paymentMethod = $request->get('payment_method');

            $order->update(['payment_method' => $paymentMethod]);
            session()->put('payment_method', $paymentMethod);

            if($paymentMethod === 'cod') {
                $order->update([
                    'status' => OrderEnum::COMPLETED->value,
                    'confirmed_at' => now()->toDateString(),
                ]);

                $this->orderService->sendOrderCompletedEmail($order);

                $this->orderService->cleanupForSession();

                return redirect()->route('front.order_completed');
            }

            return redirect()->route('front.payment');
        }

        $paymentMethod = session('payment_method');

        return view('front.checkout.payment-method', compact('paymentMethod'));
    }

    public function payment()
    {
        $order = $this->pendingPaypalOrder();
        if (!$order) {
            return redirect()->route('front.payment_method_choose');
        }

        return view('front.checkout.payment', [
            'paypalClientId' => $this->paymentService->getPaypalClientId(),
            'paypalCurrency' => $order->currency,
        ]);
    }

    private function pendingPaypalOrder(): ?Orders
    {
        if (session('payment_method') !== 'paypal') {
            return null;
        }

        return Orders::where('status', OrderEnum::PENDING->value)
            ->where('payment_method', 'paypal')
            ->has('items')
            ->find((int) session('myOrder'));
    }

    public function createPaypalOrder(): JsonResponse
    {
        $order = $this->pendingPaypalOrder();
        if (!$order || !$this->paymentService->getPaypalClientId()) {
            return response()->json(['message' => __('cart.paypal_unavailable')], 422);
        }

        try {
            $gateway = $this->orderService->getPaymentGateway('paypal');
            $paypalOrder = $gateway->createOrder([
                'purchase_units' => [[
                    'reference_id' => (string) $order->id,
                    'amount' => [
                        'currency_code' => $order->currency,
                        'value' => number_format((float) $order->amount, 2, '.', ''),
                    ],
                ]],
            ], $gateway->getAuthToken());

            if (empty($paypalOrder['id'])) {
                throw new RuntimeException('PayPal returned no order ID.');
            }

            $order->update(['order_id' => $paypalOrder['id']]);

            return response()->json(['id' => $paypalOrder['id']]);
        } catch (RuntimeException | ConnectionException $e) {
            report($e);

            return response()->json(['message' => __('cart.paypal_unavailable')], 502);
        }
    }

    public function capturePaypalOrder(Request $request): JsonResponse
    {
        $order = $this->pendingPaypalOrder();
        if (!$order || $order->order_id !== $request->input('orderId') || !$this->paymentService->getPaypalClientId()) {
            return response()->json(['message' => __('cart.paypal_unavailable')], 422);
        }

        try {
            $gateway = $this->orderService->getPaymentGateway('paypal');
            $result = $gateway->captureAndPay(['orderId' => $order->order_id], $gateway->getAuthToken());
        } catch (RuntimeException | ConnectionException $e) {
            report($e);

            return response()->json(['message' => __('cart.paypal_unavailable')], 502);
        }

        $capture = $result['purchase_units'][0]['payments']['captures'][0] ?? [];
        if (($result['id'] ?? null) !== $order->order_id
            || ($result['status'] ?? null) !== 'COMPLETED'
            || ($capture['status'] ?? null) !== 'COMPLETED'
            || ($capture['amount']['currency_code'] ?? null) !== $order->currency
            || ($capture['amount']['value'] ?? null) !== number_format((float) $order->amount, 2, '.', '')) {
            return response()->json(['message' => __('cart.paypal_unconfirmed')], 422);
        }

        $completed = $this->orderService->updateOrderPaymentSuccess($order, $order->order_id);
        $this->orderService->sendOrderCompletedEmail($completed);
        $this->orderService->cleanupForSession();

        return response()->json(['status' => 'COMPLETED']);
    }

    public function cancelPaypal(Request $request)
    {
        $orderId = session()->get('myOrder');

        if($orderId && session('payment_method') === 'paypal') {
            $order = Orders::find($orderId);

            if($order && $order->status === OrderEnum::PENDING->value) {
                $this->orderService->cancelOrder($orderId, (string) $request->get('orderID'));
            }
        }

        $this->orderService->cleanupForSession();

        return view('front.orders.cancel');
    }
}
