@extends('layouts.front')

@section('head_js')
    @if($paypalClientId)
        <script src="https://www.paypal.com/sdk/js?client-id={{ urlencode($paypalClientId) }}&amp;currency={{ $paypalCurrency }}&amp;components=buttons"></script>
        <script defer src="{{ asset('assets/js/payment.js') }}?v=3"></script>
    @endif
    <link href="{{ asset('assets/css/front/pp.css') }}" rel="stylesheet" type="text/css">
@endsection

@section('content')
    <div id="overlay" class="d-flex justify-content-center align-items-center d-none">
        <div class="spinner-border text-primary" role="status"></div>
    </div>
    <header class="py-5 align-content-start">
        <div class="container ">
            <div class="row">
                <div class="col">
                    <h1 class="display-6 text-center">{{ __('cart.cart_payment_title') }}</h1>
                    <hr />
                </div>
            </div>
        </div>
    </header>

    <div class="container-fluid mt-3 mb-4">
        <div class="row justify-content-center mb-3">
            <div class="col-md-10">{!! __('text.payment_page_content') !!}</div>
        </div>
        <div class="row justify-content-center mb-3">
            <div class="col-md-4">
                <div id="paypal-button-container"
                     data-create="{{ route('front.payment.api.order.create', [], false) }}"
                     data-capture="{{ route('front.payment.api.order.update', [], false) }}"
                     data-success="{{ route('front.order_completed', [], false) }}"
                     data-cancel="{{ route('front.payment.order.cancel', [], false) }}"
                     data-expired="{{ __('cart.checkout_expired') }}"
                     data-error="{{ __('cart.paypal_unavailable') }}"
                     data-unconfirmed="{{ __('cart.paypal_unconfirmed') }}"></div>
                <div id="paymentResponse" role="alert">
                    @unless($paypalClientId) {{ __('cart.paypal_unavailable') }} @endunless
                </div>
                <a href="{{ route('front.payment_method_choose') }}">{{ __('cart.payment_method_choose') }}</a>
            </div>
        </div>
    </div>
@endsection
