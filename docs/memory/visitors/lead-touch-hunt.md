---
name: lead-touch-hunt
description: Bug hunt of the first and last touch (lead_touch.php, its save paths) and the Lead sources screen (PR #16393): what was fixed, what read clean, what was left and why
module: lead_touch
---

## What did the hunt fix?
- A deposit booking (paid hold) made no lead: `pg_booking_deposit_mark_paid()` turns the hold into a booking without `pg_booking_confirm()`, the only caller of `pg_lead_became_booking()`. The booking still counted as an earlier lead act, so the person's later form made none either; the contact never showed under Leads. Now asked there for a `site`/`link` booking.
- An order completed by the payment service's message made no customer: PayTR completes every order in `pg_order_complete_from_payment()`, and a card callback can beat the return, whose `submit_order()` then finds the order complete and skipped `pg_lead_tie()` / `pg_lead_became()`. Both paths ask now (`lead-touch-save-paths.md`).

## What read clean?
- `pg_lead_touch_pick()`, the verdict order, the lock, `pg_lead_touch_earlier()` (own record left out, cancelled booking and hold no act).
- A merge: `contacts.php` moves `lead_visits`, `contact_journey`, `orders`, `forms`; the report counts the earliest row of a kind; a cancelled first order is taken over by the next counting one, moved orders included.
- A refunded or cancelled first order, a paid invoice without an order, a partial return reaching paid (`erp_invoice_refresh_paid()` needs a payment above 0).
- Period bounds in the site's time zone (`pg_delivery_scorecard_bounds()`, the API's `strtotime()` the same); the Next arrow at the current month stays there, as on the other report screens.
- Counts, totals, shares, the empty state, Excel; at phone width the table frame scrolls sideways (`.pg-report-frame-body`).

## What was left, and why?
- An order completed only by the callback while the person has no visit tied yet (the PayTR visitor never passes `submit_order()`): no tie, so no touch and no customer row. A tie needs the visitor's own request.
- When the callback writes the customer row before the return ties the checkout visit, the last touch is the latest visit tied before it, not the checkout's own.
- A lead whose visits were all trimmed by the keep period (13 months) and who then orders gets `no_visit`: no customer row, as memory says (no tied visit, no row).

Related: docs/memory/visitors/lead-sources-report.md, docs/memory/visitors/lead-sources-customer-rule.md
