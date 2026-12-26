# Compatibility findings

Research snapshot: 26 December 2026. Re-check upstream documentation before each release.

## Bit Form

### Published payment model

Bit Form's payment setup documentation currently names these built-in gateways:

- PayPal
- Stripe
- Razorpay
- Mollie
- Square
- Authorize.net

Payment fields are a Bit Form Pro feature. The current payment documentation says developers can connect another gateway through the Custom Payment Webhook.

### Documented custom-payment contract

The Bit Form Pro documentation describes:

1. The gateway creates a payment and includes metadata named exactly `formID`, `entryID` and `fieldKey`.
2. The gateway posts the successful payment details to `/wp-json/bitform/v1/payments/custom_payment` (or the plain-permalink REST query form).
3. Bit Form passes the decoded body to `bitform_custom_payment_verify`. Since Bit Form Pro 3.3.0, the filter must return `true`; otherwise the callback is rejected.
4. On acceptance, Bit Form fires `bitform_custom_payment_transaction_success`.
5. The documented persistence API is `BitCode\\BitFormPro\\API\\CustomPayment::savePaymentInfo($formId, $entryId, $fieldKey, $paymentType, $transactionId, $paymentStringData)`.

The plugin must independently verify the Bachs event before returning true. It must not trust a callback merely because it reached the Bit Form REST endpoint.

### Native gateway status

The public payment docs show a fixed list of gateways and document the custom webhook route, not a public gateway registration API for adding a tile to Available Payment Gateways or a Bachs account connector. Bit Apps support has also publicly stated that there is no custom gateway UI at present, while recommending action hooks/webhooks.

**Conclusion:** the public contract supports a custom-payment integration, not confirmed native gateway registration. No undocumented classes, database tables, admin endpoints or frontend builder internals will be patched. Native registration is blocked pending an explicit supported API from Bit Apps or verified authorized source-level evidence.

### Required validation against an actual site

- Obtain the user's installed Bit Form and Bit Form Pro versions.
- Confirm that Pro is active and the custom payment verification filter is present.
- Confirm the exact timing at which the form entry and payment field key become available for a pending checkout.
- Confirm how the form frontend expects a custom payment flow to initialize and return.
- Verify the documented `savePaymentInfo()` behavior and error handling on the installed Pro release.
- Test compatibility against the user's licensed installation; public docs alone cannot prove runtime compatibility.

## Bachs

### Environments and credentials

| Environment | API base URL | Key prefix | Money movement |
|---|---|---|---|
| Sandbox | `https://sandbox-api.bachs.io` | `sk_sandbox_` | Simulated |
| Production | `https://api.bachs.io` | `sk_live_` | Real |

Keys are sent as Bearer credentials. The integration needs only the least-privilege scopes required for creating checkouts and reading payment state. Sandbox and production accounts, keys and webhook endpoints are separate.

### Checkout and confirmation

Bachs documents server-side creation of checkout sessions using `POST /v1/checkout-sessions`, with an `Idempotency-Key` header. The server retains the checkout identifier and links it to the pending WordPress/Bit Form transaction. The current Elements guide documents an embedded flow: create a session with `ui_mode: "embedded"`, receive `checkout_id` plus `client_secret` (and `checkout_url: null`), then initialize `window.Bachs().initCheckout({ clientSecret })` in the browser. The guide explicitly supports crypto through the embedded checkout: select `crypto`, choose from `checkout.cryptoAssets`, call `checkout.confirm()`, and render the returned deposit instructions. The customer-facing Bit Form experience therefore needs a front-end adapter that mounts the Bachs checkout UI; a plain redirect URL must not be assumed for embedded mode. The hosted/overlay checkout flow remains a separate API mode and must be pinned to its own current reference before implementation.

### Embedded crypto checkout details

The Elements guide documents these browser-side steps after the server creates the session:

- Load the sandbox script `https://sandbox-checkout.bachs.io/v1/bachs.js` (do not load the older overlay script on the same page).
- Initialize with the server-issued `client_secret`; never expose the secret API key.
- Switch to `crypto`, select a valid `code` from `checkout.cryptoAssets`, and call `checkout.confirm()`.
- Render the returned crypto instructions, including address, asset, network, amount, memo, expiry and QR payload when present.
- Treat the browser result only as UI state. Wait for the signed server webhook before marking the Bit Form entry paid.

The documented Elements API also exposes `cryptoDeposit` states such as `awaiting_payment`, `partially_paid` and `expired`; partial payment must not be treated as full settlement.

### Webhook contract

Bachs documents V2 signatures in `X-Bachs-Signature-V2`:

- Header format includes `t=<unix timestamp>` and one or more `v1=<hex signature>` values.
- Expected digest: HMAC-SHA256 of `<timestamp>.<raw request body>` using the endpoint signing secret.
- Enforce a bounded timestamp tolerance (the documented example uses 300 seconds).
- Compare signatures in constant time.
- Parse JSON only after preserving the exact raw request body for signature verification.
- Deduplicate on the event's unique `id`.

Relevant payment events include `checkout.completed`, `collection.succeeded`, `collection.failed` and, for crypto collection flows, `collection.underpaid`. Event names and payload details must be checked against the actual payment method and the account's enabled configuration.

### Payment acceptance rules

A payment can be recorded only after a verified event or a server-side Bachs retrieval confirms the payment. Match the checkout/payment reference, expected amount, currency, status and Bit Form metadata against the pending local transaction. A browser redirect alone never marks payment successful.

## Cross-version strategy

- Support the widest practical range of Bit Form + Bit Form Pro versions, not just the newest release or the user's currently installed version.
- Treat Bit Form and Bit Form Pro as a matched pair. Their release notes explicitly require coordinated upgrades for some versions; do not assume arbitrary core/Pro combinations work.
- Detect capabilities at runtime (required filters, actions, and payment persistence API) rather than relying only on version strings.
- Keep compatibility adapters isolated by documented API generation. Where Bit Form changes a public namespace or signature, add an adapter and tests while retaining older documented aliases where available.
- Maintain an automated matrix of Bit Form/Pro pairs and PHP/WordPress combinations. Mark each combination supported only after integration tests pass.
- For releases lacking the documented custom-payment lifecycle, disable payment processing and explain the missing requirement. Never simulate compatibility by patching private internals.
- Historical versions that require unsupported PHP/WordPress versions cannot be promised as supported. The aim is maximum safe coverage, not an unconditional claim of every release ever published.

Bit Form release notes show why pair testing matters: Bit Form 3.4.0 raised the PHP minimum to 8.0, and its Pro release requires the matching core release; the changelog also documents a namespace migration while preserving old class aliases. These changes make capability detection and a version matrix preferable to one fixed version check.

## Compatibility matrix

| Area | Finding | Status |
|---|---|---|
| WordPress plugin packaging | Standard standalone plugin is viable | Confirmed in principle |
| Bit Form Pro payment fields | Pro required | Documented |
| Bit Form custom payment callback | Verification filter + success action documented | Documented |
| Bit Form native gateway registration | No public extension contract found | Blocked / unconfirmed |
| Bachs sandbox credentials | Separate sandbox API and simulated charges | Documented |
| Bachs embedded checkout creation | `ui_mode: embedded`, `checkout_id`, `client_secret`; browser initializes Elements | Documented; not yet implemented |
| Bachs embedded crypto selection | `cryptoAssets`, `updateCryptoAsset()`, deposit instructions | Documented; not yet implemented |
| Bachs hosted checkout | Separate hosted/overlay mode | Not yet pinned |
| Bachs webhook verification | V2 HMAC signature and event ID documented | Documented |
| End-to-end runtime compatibility | Requires installed Bit Form Pro and Bachs sandbox | Not yet tested |

## Primary references

- Bit Form payments: https://bit-form.com/wp-docs/payments-setup/
- Bit Form custom payment webhook: https://bit-form.com/wp-docs/payments-setup/setup-custom-payment-webhook/
- Bit Form PHP action hooks: https://bit-form.com/wp-docs/developer-docs/php-action-hooks/
- Bit Form Pro changelog: https://bit-form.com/wp-docs/pro-changelogs/
- Bachs authentication: https://docs.bachs.io/authentication
- Bachs checkout Elements guide: https://docs.bachs.io/guides/checkout/elements
- Bachs webhook/signature example: https://docs.bachs.io/build/use-cases/saas-subscriptions
- Bachs WooCommerce integration (useful implementation reference, not a Bit Form adapter): https://docs.bachs.io/integrate/woocommerce
