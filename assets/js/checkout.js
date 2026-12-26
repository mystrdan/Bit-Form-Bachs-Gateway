(function () {
    'use strict';

    function showMessage(root, message, state) {
        var target = root.querySelector('.bfbg-message');
        if (target) {
            target.textContent = message;
            target.setAttribute('data-state', state || 'info');
        }
    }

    async function requestJson(url, nonce, payload) {
        var response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(payload)
        });
        var data = await response.json();
        if (!response.ok) {
            throw new Error(data.error || 'The checkout request could not be completed.');
        }
        return data;
    }

    async function pollPayment(root, statusUrl, nonce, paymentToken, checkoutId) {
        showMessage(root, 'Payment submitted. Waiting for secure confirmation…', 'pending');
        for (var attempt = 0; attempt < 40; attempt += 1) {
            var lookup = paymentToken ? { payment_token: paymentToken } : { checkout_id: checkoutId };
            var result = await requestJson(statusUrl, nonce, lookup);
            if (result.confirmed) {
                showMessage(root, 'Payment confirmed. Thank you.', 'success');
                return result;
            }
            if (['failed', 'underpaid', 'review', 'expired'].indexOf(result.status) !== -1) {
                showMessage(root, 'Payment status: ' + result.status + '. Please contact the site administrator before trying again.', 'warning');
                return result;
            }
            await new Promise(function (resolve) { window.setTimeout(resolve, 3000); });
        }
        showMessage(root, 'Your payment is still being checked. You may safely leave this page; confirmation will be handled by the merchant server.', 'pending');
        return null;
    }

    function initialize(root) {
        var button = root.querySelector('.bfbg-start');
        var startLabel = button ? button.textContent : 'Continue to payment';
        var cancelButton = root.querySelector('.bfbg-cancel');
        var paymentContainer = root.querySelector('.bfbg-payment-element');
        var config = root.getAttribute('data-config');
        var nonce = root.getAttribute('data-nonce');
        var checkoutUrl = root.getAttribute('data-rest');
        var statusUrl = root.getAttribute('data-status');
        var checkout = null;
        var sessionData = null;
        var paymentToken = '';
        var ready = false;
        var busy = false;
        var awaitingConfirmation = false;
        var returnParams = new URLSearchParams(window.location.search);
        var returnedCheckoutId = returnParams.get('checkout_id');

        if (!button || !paymentContainer) {
            return;
        }

        function handlePolledStatus(result) {
            if (!result) {
                button.disabled = false;
                button.textContent = 'Check payment status';
                return;
            }
            awaitingConfirmation = false;
            if (result.confirmed) {
                button.disabled = true;
                button.textContent = 'Payment confirmed';
                return;
            }
            if (['underpaid', 'review'].indexOf(result.status) !== -1) {
                button.disabled = true;
                return;
            }
            if (['failed', 'expired'].indexOf(result.status) !== -1) {
                sessionData = null;
                checkout = null;
                ready = false;
                button.disabled = false;
                button.textContent = 'Try again';
                if (cancelButton) { cancelButton.hidden = true; }
                showMessage(root, 'This attempt ended without payment. You can start a new secure checkout.', 'warning');
            }
        }

        function watchPayment(token, checkoutId) {
            awaitingConfirmation = true;
            pollPayment(root, statusUrl, nonce, token, checkoutId).then(handlePolledStatus).catch(function () {
                button.disabled = false;
                button.textContent = 'Check payment status';
                showMessage(root, 'Payment submitted. Confirmation is pending on the merchant server.', 'pending');
            });
        }

        if (cancelButton) {
            cancelButton.addEventListener('click', async function () {
                if (!checkout || busy || typeof checkout.cancelPayment !== 'function') {
                    return;
                }
                busy = true;
                cancelButton.disabled = true;
                try {
                    var cancelled = await checkout.cancelPayment();
                    if (cancelled) {
                        cancelButton.hidden = true;
                        showMessage(root, 'Payment attempt cancelled. You can choose another method.', 'ready');
                    } else {
                        showMessage(root, 'This payment attempt cannot be cancelled yet. Follow the instructions in the payment panel.', 'pending');
                    }
                } catch (error) {
                    showMessage(root, error && error.message ? error.message : 'The payment attempt could not be cancelled.', 'error');
                } finally {
                    busy = false;
                    cancelButton.disabled = false;
                }
            });
        }

        if (returnParams.get('bfbg_return') === '1' && returnedCheckoutId) {
            button.disabled = true;
            button.textContent = 'Checking payment…';
            watchPayment('', returnedCheckoutId);
        }

        button.addEventListener('click', async function () {
            if (busy) {
                return;
            }
            busy = true;
            button.disabled = true;

            try {
                if (awaitingConfirmation) {
                    watchPayment(paymentToken, returnedCheckoutId || undefined);
                    return;
                }
                if (!ready) {
                    showMessage(root, 'Preparing secure checkout…', 'info');
                    if (sessionData && sessionData.expires_at && Date.parse(sessionData.expires_at) <= Date.now()) {
                        sessionData = null;
                        checkout = null;
                    }
                    sessionData = sessionData || await requestJson(checkoutUrl, nonce, { config: config });
                    paymentToken = sessionData.payment_token;
                    if (!window.Bachs || typeof window.Bachs !== 'function') {
                        throw new Error('The secure Bachs checkout library did not load. Please refresh and try again.');
                    }

                    checkout = await window.Bachs().initCheckout({ clientSecret: sessionData.client_secret });
                    checkout.on('succeeded', function () {
                        watchPayment(paymentToken);
                    });
                    checkout.on('failed', function (state) {
                        var message = state && state.error && state.error.message ? state.error.message : 'The payment failed. You can try again.';
                        showMessage(root, message, 'error');
                    });
                    checkout.on('error', function (error) {
                        showMessage(root, error && error.message ? error.message : 'The payment interface encountered an error.', 'error');
                    });

                    var payment = checkout.create('payment');
                    await payment.mount(paymentContainer);
                    ready = true;
                    button.textContent = 'Pay now';
                    if (cancelButton) { cancelButton.hidden = false; }
                    showMessage(root, 'Choose a payment method, then continue securely.', 'ready');
                    return;
                }

                showMessage(root, 'Submitting payment securely…', 'pending');
                var result = await checkout.confirm();
                if (result && result.error) {
                    showMessage(root, result.error.message || 'The payment could not be confirmed.', 'error');
                } else if (result && result.paymentIntent && result.paymentIntent.status === 'succeeded') {
                    watchPayment(paymentToken);
                } else if (result && result.status === 'processing') {
                    if (cancelButton) { cancelButton.hidden = false; }
                    showMessage(root, 'Payment is processing. Waiting for merchant confirmation…', 'pending');
                    watchPayment(paymentToken);
                } else if (result && result.paymentIntent && result.paymentIntent.status === 'requires_action') {
                    if (cancelButton) { cancelButton.hidden = false; }
                    showMessage(root, 'Complete the verification step, then press the button again.', 'ready');
                } else {
                    showMessage(root, 'Follow the instructions in the secure payment panel.', 'ready');
                }
            } catch (error) {
                showMessage(root, error && error.message ? error.message : 'Checkout could not be started.', 'error');
            } finally {
                busy = false;
                button.disabled = false;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.bfbg-checkout').forEach(initialize);
    });
}());
