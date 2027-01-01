<?php

declare(strict_types=1);

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderRequest;
use App\Http\Traits\CartTrait;
use App\Models\Orders;
use App\Models\Product;


class OrdersController extends Controller
{
    use CartTrait;

    public function createOrder(OrderRequest $request)
    {
        $cart = session()->get('cart', []);

        if(empty($cart)) {
            return redirect()->route('front.index');
        }

        $data = $request->validated();

        $data['status'] = 'Pending';

        $data['order_id'] = $this->generateOrderNumber();
        $data['order_num'] = $this->getLastOrderNum();

        $data['amount'] = 0;

        foreach($cart as $item) {
            $data['amount'] += $item['real_price'];
        }

        $data['currency'] = 'EUR';

        $order = Orders::create($data);

        foreach($cart as $item) {
            $product = Product::find($item['product_id']);

            if(!$product->has_qty) {
                $product->update(['sold' => true]);
            }

            $order->items()->create([
                'product_id' => $item['product_id'],
                'quantity' => $item['quantity'],
                'price' => $item['real_price'],
                'currency' => 'EUR',
            ]);
        }

        session()->put('myOrder', $order->id);

        return redirect()->route('front.payment_and_delivery');
    }

    public function completed()
    {
        return view('front.orders.complete');
    }
}
