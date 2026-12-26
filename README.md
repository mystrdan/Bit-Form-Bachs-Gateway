# Bit Form – Bachs Gateway

An independently installable WordPress plugin for Bachs payments, with optional integrations for Bit Form Pro and Fluent Forms Pro. The core payment engine must not depend on either form builder.

## Project status

**Standalone checkout implementation in progress — sandbox end-to-end testing still required.** The plugin now includes a `[bfbg_checkout amount="25.00" currency="USD"]` shortcode, a signed server-side checkout configuration, a rate-limited REST session endpoint, the Bachs Elements Payment Element, a public opaque-token status lookup, transaction/event storage and signed webhook reconciliation. Bit Form Pro's handoff and Fluent Forms Pro's payment processor remain separate integration work. Live mode is not implemented.

### Confirmed integration facts

- Bit Form's published payment documentation lists six built-in gateways: PayPal, Stripe, Razorpay, Mollie, Square and Authorize.net.
- Bit Form Pro documents a Custom Payment Webhook for third-party gateways. The documented flow requires `formID`, `entryID` and `fieldKey` metadata, a `bitform_custom_payment_verify` filter that explicitly returns `true` after independent verification, and the `bitform_custom_payment_transaction_success` action to save payment details.
- Bit Form's public documentation does not currently describe a supported API for registering a new gateway in its native Available Payment Gateways / Connected Accounts UI. We will not patch undocumented Bit Form internals or describe the webhook adapter as native gateway registration.
- Bachs provides separate sandbox credentials and API base URL. Sandbox charges are simulated. Its checkout API supports server-created checkout sessions and signed webhook confirmation.
- Bachs webhook V2 signatures use `X-Bachs-Signature-V2`, with HMAC-SHA256 over `<timestamp>.<raw request body>`; the timestamp should be checked for freshness and event IDs deduplicated.

## Optional form-builder integrations

Bit Form, Bit Form Pro, Fluent Forms and Fluent Forms Pro are optional integrations, not plugin dependencies. The standalone checkout and transaction ledger work without either builder. Bit Form Pro's documented custom-payment webhook integration is present but still needs a licensed Pro end-to-end test. Fluent Forms Pro exposes `BasePaymentMethod` and `BaseProcessor` extension classes, including payment-method registration and a submission payment-processing lifecycle; the Bachs-specific processor and webhook-to-submission reconciliation are not yet implemented. Missing form-builder or Pro capability must never disable standalone checkout.

## Compatibility policy

The target is broad backward compatibility across Bit Form and Bit Form Pro releases wherever the required payment hooks and public APIs exist. Do not hard-code one installed version as the only supported target. Maintain a tested compatibility matrix covering supported Bit Form/Pro pairs and PHP/WordPress combinations, use version/capability adapters for documented API changes, and fail closed with a clear admin notice when a required capability is absent. Do not promise literally every historical release: unsupported PHP/WordPress environments and releases without the required payment lifecycle cannot be made compatible safely. Add each newly tested release to the matrix before claiming support.

## Integration decision

The first safe implementation target is a **standalone Bachs checkout** packaged as an independently installable WordPress plugin, with separate Bit Form Pro and Fluent Forms Pro adapters as optional integrations. It will use only the documented Bit Form verification and success hooks. This is a supported documented integration path, but it is **not equivalent to a native gateway tile/account connector**.

A true native gateway listing remains a compatibility blocker until Bit Apps supplies or confirms a supported gateway registration contract (or we can verify one in the licensed plugin source with permission). We will keep the adapter boundary modular so a native adapter can be added later without rewriting the Bachs client.

## Safety boundaries

- Sandbox only during development; live mode stays unavailable/disabled.
- Bachs secret keys and webhook secrets stay server-side and must never be committed.
- Browser return/redirect is not proof of payment.
- Verify Bachs signatures against the raw body before trusting an event.
- Check event freshness, event type, checkout/payment reference, amount, currency and Bit Form metadata before accepting payment.
- Persist processed event IDs and make webhook handling idempotent.
- Use server-side idempotency keys when creating checkout sessions.
- Do not store or handle raw card data.
- Never mark an entry paid based solely on browser-supplied values.

## Planned milestones

1. **Plugin foundation and sandbox client** — implemented; additional QA ongoing.
2. **Webhook verification and reconciliation** — implemented for checkout.completed and collection.succeeded; end-to-end sandbox verification outstanding.
3. **Standalone checkout** — shortcode, signed configuration, REST session creation, Bachs Elements Payment Element and status endpoint implemented; sandbox E2E QA outstanding.
4. **Admin transaction ledger** — read-only latest-50 transaction view implemented.
5. **Bit Form Pro adapter** — documented custom-payment callback implemented; licensed Pro compatibility testing outstanding.
6. **Fluent Forms Pro adapter** — documented extension points researched; payment method and processor not yet enabled.
7. **Automated tests and local WordPress QA** — continue expanding test coverage and test with real installed plugin versions.
8. **Native Bit Form gateway feasibility** — revisit only with a supported registration contract.

## Requirements (provisional)

- WordPress and PHP minimums will be set after the supported Bit Form Pro compatibility range is verified.
- Bit Form and Bit Form Pro are optional. Bit Form Pro is needed only for its optional payment-entry handoff.
- Fluent Forms and Fluent Forms Pro are optional. Fluent Forms Pro is needed only for its optional payment-method integration.
- A Bachs sandbox account and appropriately scoped sandbox API key are required for end-to-end payment tests.

## Current implementation

- WordPress admin page under Settings → Bit Form Bachs stores sandbox credentials without displaying saved values and exposes the webhook endpoint.
- The connection test calls Bachs' sandbox checkout-settings endpoint.  
- A read-only transaction ledger is available under Settings → Bachs Transactions and shows the latest 50 local transactions.
- Payment and webhook-event tables are created on activation.
- Checkout session creation uses Bachs embedded mode and server-side pricing, metadata and idempotency headers.  
- The `[bfbg_checkout amount="25.00" currency="NGN"]` shortcode renders the standalone Bachs Elements Payment Element. Its amount/currency configuration is HMAC-signed server-side; the REST endpoint does not accept a client-modified price. Return URLs must be HTTPS and belong to the same WordPress host.  
- Standalone checkout session creation is rate-limited, and the browser receives only a short-lived Bachs client secret plus an opaque payment-status token. Returned failed or expired attempts can start a fresh checkout; underpaid and review states remain blocked pending merchant review.  
- Both `checkout.completed` and `collection.succeeded` events are recognized, with amount/currency/reference checks before the local record is marked paid. Conflicting late events cannot downgrade an already verified transaction.
- Bachs webhook events are verified against the raw request body, checked for freshness, matched to checkout amount/currency/reference and Bit Form metadata, then deduplicated.
- A verified paid Bit Form event is forwarded internally to Bit Form's documented custom-payment route. The adapter verifies the local paid state and calls the documented `savePaymentInfo()` API.  
- Fluent Forms Pro capability detection and API research are present; no Bachs Fluent Forms payment processor is enabled yet.
- Use `[bfbg_checkout amount="25.00" currency="NGN"]` to render the standalone checkout on a WordPress page. Amount and currency are signed into the server-rendered shortcode configuration; the public REST endpoint does not accept a client-edited price. The page loads the Bachs sandbox Elements SDK and mounts its Payment Element. Payment confirmation remains server-authoritative: the browser only displays progress, while the signed Bachs webhook updates the transaction. The standalone flow has not yet passed a real sandbox checkout on a WordPress installation. Bit Form and Fluent Forms handoffs are not yet complete. Do not use this development build to collect real customer payments.

## Documentation

- [Compatibility findings](docs/compatibility.md)
- [Architecture and security design](docs/architecture.md)

## Development policy

No production credentials, live transactions, undocumented Bit Form internals, or bypasses of Bit Form licensing. Every milestone must include reproducible tests and an explicit readiness report.
