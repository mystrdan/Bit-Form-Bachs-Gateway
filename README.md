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

Bit Form, Bit Form Pro, Fluent Forms and Fluent Forms Pro are optional integrations, not plugin dependencies. The plugin must install, activate, configure Bachs, create and reconcile its own standalone checkouts, and retain its own transaction records when neither form builder is installed. Bit Form Pro uses its documented custom-payment webhook lifecycle. Fluent Forms Pro exposes documented BasePaymentMethod and BaseProcessor extension classes; the Bachs adapter for that API is still being built and must not be represented as ready. Missing form-builder or Pro capability must never disable standalone checkout.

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

1. **Research baseline** — confirm Bit Form Pro requirements and Bachs API/webhook contract. (In progress.)
2. **Plugin foundation** — activation checks, settings, environment separation, diagnostics and uninstall-safe behavior.
3. **Bachs sandbox client** — server-side checkout creation with strict input validation and idempotency.
4. **Webhook verification** — raw-body signature verification, timestamp tolerance, event deduplication and payment reconciliation.
5. **Standalone checkout** — own shortcode, signed configuration, secure server-side session creation, embedded Bachs Elements and webhook reconciliation without Bit Form. (Implementation slice added; sandbox E2E QA outstanding.)
6. **Optional Bit Form Pro adapter** — documented verification filter and payment-success action; save payment only after verified server-side confirmation.
7. **Optional Fluent Forms Pro adapter** — documented BasePaymentMethod/BaseProcessor integration; verify actual processor and submission lifecycle before enabling.\n8. **Automated tests** — signature, replay, duplicate event, wrong amount/currency/reference, missing metadata, API failure and compatibility tests.\n9. **Local WordPress QA** — install and test against the user's licensed Bit Form Pro installation and a Bachs sandbox account.
10. **Native gateway feasibility** — revisit only with a supported Bit Form extension contract.

## Requirements (provisional)

- WordPress and PHP minimums will be set after the supported Bit Form Pro compatibility range is verified.
- Bit Form and Bit Form Pro are optional. Bit Form Pro is needed only for its optional payment-entry handoff.\n- Fluent Forms and Fluent Forms Pro are optional. Fluent Forms Pro is needed only for its optional payment-method integration.
- A Bachs sandbox account and appropriately scoped sandbox API key are required for end-to-end payment tests.

## Current implementation

- WordPress admin page under Settings → Bit Form Bachs stores sandbox credentials without displaying saved values and exposes the webhook endpoint.
- The connection test calls Bachs' sandbox checkout-settings endpoint.
- Payment and webhook-event tables are created on activation.
- Checkout session creation uses Bachs embedded mode and server-side pricing, metadata and idempotency headers.
- Bachs webhook events are verified against the raw request body, checked for freshness, matched to checkout amount/currency/reference and Bit Form metadata, then deduplicated.
- A verified paid event is forwarded internally to Bit Form's documented custom-payment route. The adapter verifies the local paid state and calls the documented `savePaymentInfo()` API.
- Use `[bfbg_checkout amount="25.00" currency="NGN"]` to render the standalone checkout on a WordPress page. Amount and currency are signed into the server-rendered shortcode configuration; the public REST endpoint does not accept a client-edited price. The page loads the Bachs sandbox Elements SDK and mounts its Payment Element. Payment confirmation remains server-authoritative: the browser only displays progress, while the signed Bachs webhook updates the transaction. The standalone flow has not yet passed a real sandbox checkout on a WordPress installation. Bit Form and Fluent Forms handoffs are not yet complete. Do not use this development build to collect real customer payments.

## Documentation

- [Compatibility findings](docs/compatibility.md)
- [Architecture and security design](docs/architecture.md)

## Development policy

No production credentials, live transactions, undocumented Bit Form internals, or bypasses of Bit Form licensing. Every milestone must include reproducible tests and an explicit readiness report.
