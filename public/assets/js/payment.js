(() => {
    const container = document.getElementById('paypal-button-container');
    const config = container.dataset;
    const message = document.getElementById('paymentResponse');
    const overlay = document.getElementById('overlay');

    if (!window.paypal?.Buttons) {
        message.textContent = config.error;
        return;
    }

    async function post(url, body, fallback) {
        message.textContent = '';
        overlay.classList.remove('d-none');
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify(body),
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error('Checkout HTTP ' + response.status);
            }
            return result;
        } catch (error) {
            message.textContent = fallback;
            throw error;
        } finally {
            overlay.classList.add('d-none');
        }
    }

    function showError() {
        if (!message.textContent.trim()) message.textContent = config.error;
    }

    window.paypal.Buttons({
        async createOrder() {
            const result = await post(config.create, {}, config.error);
            if (!result.id) throw new Error(config.error);
            return result.id;
        },
        async onApprove({ orderID }) {
            const result = await post(config.capture, { orderId: orderID }, config.unconfirmed);
            if (result.status !== 'COMPLETED') {
                message.textContent = config.unconfirmed;
                throw new Error(config.unconfirmed);
            }
            window.location.assign(config.success);
        },
        onCancel({ orderID }) {
            window.location.assign(config.cancel + '?orderID=' + encodeURIComponent(orderID));
        },
        onError: showError,
    }).render(container).catch(showError);
})();
