# Architecture and security design

## Product boundary

Ship one independently installable WordPress plugin. Its core owns Bachs credentials, checkout creation, webhook verification, diagnostics, standalone checkout UI and transaction records. Bit Form, Bit Form Pro, and Fluent Forms Pro are optional adapters; none may be a hard dependency for core operation.

The first milestone is a **standalone Bachs checkout**, with optional Bit Form Pro and Fluent Forms Pro payment-entry handoffs. Do not make Bit Form Pro a prerequisite for core payment processing. The sandbox foundation now includes admin credential storage, transaction/event tables, a server-side embedded checkout client, checkout orchestration, and a signed webhook route. The standalone shortcode, signed server-side checkout configuration, rate-limited REST session creation, embedded Bachs Elements frontend, and opaque payment-status lookup are implemented as a first integration slice. The full lifecycle still needs sandbox verification, durable resume behavior, admin transaction views, and Bit Form/Fluent Forms entry bridges. Keep the Bit Form adapter isolated so a future officially supported native gateway adapter can be introduced without replacing the Bachs API client or payment domain logic.

## Proposed module layout

```text
bitform-bachs-gateway/
├── bitform-bachs-gateway.php
├── uninstall.php
├── readme.txt
├── includes/
│   ├── Plugin.php
│   ├── Admin/
│   │   ├── Settings.php
│   │   └── Diagnostics.php
│   ├── Bachs/
│   │   ├── Client.php
│   │   ├── CheckoutService.php
│   │   └── WebhookVerifier.php
│   ├── BitForm/
│   │   ├── Compatibility.php
│   │   └── CustomPaymentAdapter.php
│   ├── Payments/
│   │   ├── PendingPaymentRepository.php
│   │   ├── PaymentReconciler.php
│   │   └── EventRepository.php
│   └── Support/
│       ├── Logger.php
│       └── Sanitizer.php
├── assets/
├── languages/
└── tests/
    ├── unit/
    └── integration/
```

Avoid a React build or Node runtime dependency in the WordPress plugin. Use WordPress/PHP primitives unless a concrete frontend requirement justifies a small isolated script.

## Implemented sandbox foundation

The current code includes the settings screen, sandbox API client, embedded session orchestration service, database schema/repository, V2 signature verifier, REST webhook controller, standalone shortcode/REST checkout path, and optional Bit Form custom-payment adapter. Fluent Forms Pro capability detection is present; its processor is not yet implemented. The standalone service is invoked by the [bfbg_checkout] shortcode. Form-builder payment-field flows remain separate optional integration work. The webhook route is registered at `/wp-json/bfbg/v1/webhook`; configure that URL in the Bachs sandbox webhook settings. The admin settings page displays the endpoint and can test the sandbox API key against checkout settings.

The Bit Form adapter forwards a verified event through WordPress' internal REST dispatcher to the documented Bit Form Pro custom-payment route. Its verification filter only accepts a matching local payment in `paid_verified` state, and its success action claims the transaction before calling `savePaymentInfo()`. This sequence remains provisional until it is exercised against the actual licensed Pro plugin.

## Payment lifecycle

1. **Prepare:** Bit Form's documented frontend integration must provide a trustworthy pending entry context. Validate form ID, entry ID and payment field key server-side. Do not assume the entry lifecycle until tested against the installed Pro version.
2. **Create:** Server validates amount/currency and creates a Bachs sandbox checkout with a unique idempotency key. Persist a pending local record that binds the Bachs checkout/reference to the Bit Form metadata.
3. **Redirect/checkout:** Return only the minimum checkout URL/token needed by the browser. Never expose the Bachs secret key or webhook signing secret.
4. **Receive:** Dedicated WordPress REST endpoint reads the raw request body, validates the Bachs signature and timestamp, then parses the event.
5. **Reconcile:** Confirm event type, checkout/reference, amount, currency, payment status and stored Bit Form metadata. Where required, retrieve checkout/payment status from Bachs server-to-server.
6. **Deduplicate:** Atomically claim the Bachs event ID. Repeated delivery must not create a second payment record.
7. **Persist:** Persist the verified payment in the plugin's own transaction ledger in all modes. If the optional Bit Form Pro integration is available and the payment belongs to a Bit Form entry, additionally feed it into Bit Form's `bitform_custom_payment_verify` / `bitform_custom_payment_transaction_success` lifecycle and documented `savePaymentInfo()` method.
8. **Acknowledge:** Return a successful webhook response only after durable processing or safe idempotent acceptance. Return a retryable error if a transient failure prevents processing.

The exact sequencing between each form builder's pending submission/entry creation and checkout launch is a required integration test, not an assumption. Fluent Forms uses its documented Pro BasePaymentMethod/BaseProcessor extension API; do not mark its adapter ready until the class registration, payment action and verified webhook reconciliation have been tested against licensed Pro releases.

## Settings

Initial admin settings should be deliberately small:

- Environment: sandbox only in the MVP.
- Sandbox API key.
- Sandbox webhook signing secret.
- Connection/diagnostics status.
- Debug logging toggle, with secrets and personal/payment data redacted.

Use WordPress Settings API, capability checks and nonces. Never display saved secrets back in full. Prefer constants/environment configuration for deployments that require stronger secret management. Do not add a live-mode selector until the sandbox lifecycle is complete and separately reviewed.

## Trust boundaries

### Browser

Untrusted. It may carry a checkout return and display status, but it cannot assert that a payment succeeded, set a trusted transaction amount, choose another user's entry, or supply a webhook secret.

### WordPress server

Owns the pending payment record and Bit Form association. Revalidate all identifiers and values against server-side records.

### Bachs API

Authenticated with a sandbox secret key stored server-side. Use a strict fixed API host selected by environment; never accept an arbitrary API URL from a request or admin input.

### Bachs webhook

Authenticate the exact raw body with the endpoint signing secret and timestamp. Parse only after signature validation. Use constant-time comparison and persistent event-ID deduplication.

### Bit Form Pro

Treat its documented filter/action/API as an integration boundary. Detect missing or incompatible Pro components and fail closed. Do not invoke undocumented internal classes or write directly to Bit Form database tables.

## Data model (initial proposal)

A custom table may be justified for reliable concurrency and webhook deduplication; finalize only after checking the supported WordPress DB patterns and retention requirements.

Pending payment fields:
- internal UUID
- Bachs checkout ID and merchant reference
- Bit Form form ID, entry ID and field key
- expected amount and ISO currency
- status (pending, paid, failed, underpaid, expired, review)
- created/updated timestamps

Webhook event fields:
- Bachs event ID (unique)
- event type
- related checkout/reference
- received/processed timestamps
- processing outcome

Do not store full raw webhook payloads by default. If diagnostic payload retention is ever added, redact personal data and apply a short configurable retention period.

## Test plan

### Unit tests

- Valid Bachs V2 signature.
- Missing/malformed signature.
- Expired/future timestamp outside tolerance.
- Wrong signing secret.
- Multiple V1 signatures during secret rotation.
- Raw-body whitespace/encoding mismatch.
- Duplicate event ID.
- Unsupported event type.
- Amount mismatch and currency mismatch.
- Checkout/reference mismatch.
- Missing or malformed Bit Form metadata.
- Missing Bit Form Pro integration class/filter/action.

### Integration tests

- Create a sandbox checkout and verify the expected checkout response.
- Receive a real Bachs sandbox webhook.
- Confirm Bit Form entry payment is saved once.
- Replay the same webhook and confirm no duplicate payment.
- Confirm browser return without webhook does not mark payment paid.
- Confirm underpaid/failed/expired states do not mark payment paid.
- Test network/API timeout and webhook retry behavior.
- Test with the actual supported WordPress, PHP, Bit Form and Bit Form Pro versions.

## Release gates

No release is ready until:
- sandbox end-to-end test passes;
- all signature and reconciliation tests pass;
- no secrets appear in source, logs, browser responses or committed fixtures;
- the plugin installs, activates, deactivates and uninstalls safely;
- compatibility checks fail closed;
- the native-gateway limitation is clearly represented in user-facing documentation.
