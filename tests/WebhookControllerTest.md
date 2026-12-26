# Webhook reconciliation test plan

The controller deliberately accepts a payment only from a valid Bachs V2
signature and a checkout.completed event whose payment_status is paid.
It compares the event checkout ID, amount, currency and merchant reference
with the pending local transaction.

Before release, add WordPress integration tests with a disposable database for:

- valid signed, correctly matched paid event -> paid_verified;
- modified raw body or stale signature -> HTTP 400;
- unknown checkout -> HTTP 404;
- amount, currency or reference mismatch -> review, never paid;
- duplicate event ID -> acknowledged without a second state transition;
- collection.underpaid -> underpaid, never paid;
- failed collection -> failed;
- database write failure -> HTTP 500 so Bachs retries.

paid_verified means the Bachs payment is authenticated and reconciled locally.
It does not yet mean Bit Form has been marked paid. The documented Bit Form
success lifecycle must be integrated and tested separately before fulfilment.
