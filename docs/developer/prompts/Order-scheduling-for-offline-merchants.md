
What You Need to Decide:
1-Payment Timing: Charge now or at fulfillment?
2-Auto-Promotion: Automatically confirm when merchant comes online?
3-Scheduling Window: ASAP-only or allow specific times up to 7 days?
4-Refund Policy: Full refund if merchant rejects scheduled order?
5-No Active Menus: Handle this in Phase 1 or Phase 2?

Once you approve these decisions, implementation can proceed with high confidence.

-------------------------------------------------

ok, thank you <3  how do these answers look to you?  i also updated the sql\schema.sql file


1 - Charges should be handled the same as normal checkout (Stripe creates the session, but charges don't happen until the merchant comes "Online", then the scheduled orders should appear in the queue as pending merchant acceptance)

2 - No - When the merchant comes "Online", then the scheduled orders should appear in the queue as pending merchant acceptance

3 - both

4 - Yes

5 - Show as pending acceptance, also add an flag/indicator to items on the order_pending card that do not belong to an active Category





---------------------------------------------------

Phase 1B Implementation Tasks:

□ Task 1: Update checkout session for scheduled orders (1 hour)
  └─ Detect when merchant is offline
  └─ Add payment_intent_data with capture_method: manual
  └─ Store customer's scheduling preference

□ Task 2: Create promote_scheduled_order endpoint (1.5 hours)
  └─ Build API handler
  └─ Call Order::promoteFromScheduled()
  └─ Capture Stripe payment
  └─ Handle capture failures

□ Task 3: Create cancel_scheduled_order endpoint (1.5 hours)
  └─ Build API handler
  └─ Call Order::cancelScheduled()
  └─ Refund Stripe payment
  └─ Handle refund failures

□ Task 4: Testing & Error Handling (1 hour)
  └─ Test promotion flow
  └─ Test cancellation flow
  └─ Test error scenarios