# Neighborhub walk-in POS checkout plan

## Goal

Allow authorized merchant staff to record cash or separately approved external
card-terminal payments and send walk-in orders to the existing kitchen queue.
The application does not process external card payments or automatic refunds.
Merchant sandbox mode produces clearly labeled simulated transactions with no
payment collected. Cash and external-terminal totals include optional tips but
do not include the Stripe processing fee.

## Implementation

**Status:** Implemented, with deployment and operational verification still
required. The POS UI and API use a persisted server-priced quote, and completed
walk-in orders enter the existing kitchen queue. Focused PHPUnit and browser
tests pass; the migration and transaction behavior were also exercised against
an isolated MySQL database. The migration has not been applied to a shared
database, and no real payment has been tested.

1. Add a forward-only migration compatible with both fresh and existing
   installations. Support anonymous customers, walk-in order type, a separate
   payment status and method, the staff member recording payment, and a
   globally unique quote identifier. Preserve existing orders and defaults.
   Do not modify the checksummed baseline migration.
2. Replace the existing `create_pos_order` stub with an authorized POS workflow
   using the actual order and item schema. Validate all lines and quantities,
   merchant ownership, availability, and customization selections. Calculate
   modifier prices and totals from the server catalog, using precise monetary
   arithmetic; reject invalid or unavailable items rather than silently dropping
   them. Use a server-verified quote before staff collect or confirm payment.
3. Persist orders and items atomically. Use a stable idempotency key and reject
   reuse with a different request. Ensure retries and ambiguous network failures
   cannot create duplicate orders or encourage staff to collect payment twice.
   Store walk-ins with a fulfillment state supported by the existing queue and
   record payment separately from fulfillment. Never send cash or external-card
   amounts through Stripe capture or credit them to the internal vault.
4. Reuse the POS catalog and cart. Preserve existing online checkout behavior,
   while adding cash and external-terminal actions with server-verified amounts,
   explicit payment confirmation, clear sandbox labels, error recovery, and a
   receipt or confirmation. Clear only the active merchant's cart, and only
   after the order is durably recorded.
5. Show walk-in payment details on kitchen cards and reports. Update all
   applicable confirmation and cancellation routes. Cancellation of a paid
   walk-in must warn staff that any refund is manual, require acknowledgment
   on the server, and never claim that a refund was issued automatically.
   Sandbox cancellations must not imply a real payment or refund occurred.
6. Add tests for both payment methods, sandbox mode, server-side prices and
   modifiers, tenant authorization, invalid items, totals, concurrent/retried
   requests, rollback, queue visibility, cancellation acknowledgments, reporting,
   and vault/Stripe isolation. Test the migration and transactional behavior
   against an isolated MySQL database as well as focused automated tests.

## Operations and limitations

- The application records staff confirmation; it cannot collect cash, charge
  or verify an external terminal, or issue or verify a refund. Staff must
  independently confirm the terminal approval and manually handle any refund.
- Do not collect a payment until the complete server quote is displayed. If
  recording fails after payment, retry the same checkout without collecting
  again. Keep the displayed quote reference for reconciliation.
- Recovery in the POS UI depends on browser local storage and the same staff
  account. Clearing browser data, losing the device, or switching accounts can
  make an unresolved checkout inaccessible in the UI; investigate the stored
  quote and payment with an administrator before attempting another sale.
- Use one active POS tab/device per checkout. Cross-tab checks and server
  idempotency do not prevent two people or devices from independently collecting
  a physical payment for different quotes.
- Quotes are retained in the database; no automatic expiration or cleanup is
  implemented. Sandbox transactions are simulated and require no real payment.

## Deployment

Back up the database and review the target schema and migration status using
the existing migration runner or admin migrations UI. Apply the migration
before deploying code that reads the new columns; see
[migration instructions](migration-how-tos.md) for baseline adoption and the
appropriate environment. Verify the schema and test in sandbox first. Before
normal use, reconcile a controlled real cash transaction and an independently
approved terminal transaction, including the manual refund process. Never
apply or test payment flows against live customer data without explicit
authorization.
