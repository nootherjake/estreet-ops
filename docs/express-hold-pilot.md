# Express payment authorization pilot (test only)

This branch adds a pure test-mode lifecycle module and a synthetic end-to-end protocol test. It is intentionally **not included in cPanel deployment** and has no API credentials, network client, public endpoint or effects on any live transaction.

## Existing production dependency
The current book-now handler creates a Checkout session with automatic invoice creation (or an actual invoice fallback). The Stripe work-order webhook listens to paid invoice events and creates the draft, writes the paid proof used by the confirmation UI/receipt and analytics, and the minute worker then handles partner assignment. Merely changing Checkout to `capture_method=manual` would leave authorizations without jobs and might produce false confirmations or missed revenue. The existing production route stays live and unchanged.

## Prototype contract
- Use test-mode Stripe Checkout for card only, explicitly disclose authorization hold rather than immediate charge, preserve requested arrival and exact JPY amount. Metadata on both session and PaymentIntent.
- Treat successful **signed** `payment_intent.amount_capturable_updated` with `requires_capture`, exact full amount, currency and booking reference as authorization only. A Checkout redirect/event is not paid confirmation.
- Provide an immediate request/authorization acknowledgment and reference; dispatch offers only after authorization verification; coordinator handles 5/10-minute no-offer/no-accept events. Use already-approved preset only for eligible work.
- Partner acceptance must match time presented to customer. An alternative requires separately recorded customer consent, never a guessed or unverified time.
- Capture precisely authorized amount after actual acceptance. Use deterministic idempotency key and reconcile uncertain API results against PaymentIntent before any retry or cancellation.
- Only signed captured success with exact amount received unlocks confirmed dispatch, customer payment receipt, financial ledger and GA purchase tracking. No partner receives a confirmed assignment/full private contact information until then.
- If customer declines or dispatch cannot be confirmed by the disclosed 20-minute test deadline, queue release of the uncaptured hold, not a refund or charge. If capture is pending, reconcile gateway state before release. No late acceptance after release.
- A duplicate, out-of-order event or webhook retry cannot rebook, recapture, or turn an authorization into revenue.

## To connect and validate before production
1. Get a dedicated Stripe **test-mode** restricted key and separate signing secret by a secure UI; do not copy them into source or logs. Create test endpoint for the three PaymentIntent events. Keep test and live stores/keys/webhook routes isolated; restrict public test access.
2. Re-read live booking handler, confirmation return handler, work-order webhook, partner acceptance and finance/analytics code before integrating. Changes must be merged against their **current** source, not an older copy. Add private booking authorization record keyed by reference (exact Stripe customer/session/PI identity, plan, amount, consented date/time, expiration); persist transitions under a single booking lock. Ensure a signed event matches saved customer and session, not just metadata. No customer data in public logs.
3. Add isolated authorization work-order state and acceptance gate; make partner offers pending and do not send confirmed travel instruction or private address before captured payment. Add coordinator view with verified alternative acceptance, decline/release, and retry/reconciliation controls. Existing invoice flow stays unchanged when flag off.
4. Test with actual Stripe test cards for successful hold/accept/capture, failed/expired authorization, no available partners, alternative accepted or rejected, duplicated or out-of-order webhooks, payment API timeout and retry, concurrent accepts, and cancellation during capture. Confirm withheld full address before capture, one receipt after capture and one GA purchase only for captured payment, and no actual email/LINE delivery outside test fixtures. Test fallback and rollback without leaving unpaid active jobs.
5. Review invoice/receipt accounting and consumer-facing bilingual wording. If invoice creation is compatible with manual capture in the pinned API, test receipt/invoice generation; if not, create a correct payment-linked receipt/accounting record after successful capture without pretending funds were collected via a duplicate invoice. Do not activate real manual capture until end-to-end test mode has passed and owner approves the exact production change.

Docs: https://docs.stripe.com/payments/place-a-hold-on-a-payment-method and https://docs.stripe.com/receipts.
