---
name: order-cancel-hunt
description: Bug hunt of an order's cancel and Restore (2026-12-20, PR #17079): what was fixed, what read clean, what was left
module: ecommerce
---

## What was fixed? (PR #17079)
- Restore wrote the status, then the cancel columns, then the refund columns in three UPDATEs; a cancel landing between them stayed cancelled with no date, reason or refund flag. Now one guarded statement, `pg_order_restore_sql()`.
- The `REFUND ACTION REQUIRED … Amount:` line and its "refunded before" line named a market order's amount with the base symbol; now `pg_order_money()`.
- Bulk Cancel Selected added the gift card parts of orders in different currencies as one figure with the base symbol, and the row Cancel's notice printed the order's figure with the base symbol; now base money at each order's rate, `pg_order_gift_card_owed_base()`.
- The gift card note was written in the canceller's language; after a customer's own cancel on a site in a third language Restore could not read it and the card stayed expired. Now `pg_log_lang()`, and Restore reads the software language too.
- Restore took event places again when tickets were switched on after a cancel that gave none back (#17077); now only for the units whose ticket it brought back (`event-tickets-waiting-list.md`).
- `cancel_order.php` wrote no audit row, so the row's Cancel and the customer's cancel were missing from the order's history; now `cancel`. Its non-owner refusal line named the row id; now the order number.

## What read clean?
- The cancel's guarded status write (`AND status NOT IN ('cancelled','incomplete')`): two presses, two tabs, customer and panel, API and panel give stock, commissions, points, referral, folder access, tickets, places and the void once.
- The payment plan (void only with nothing refunded; partly refunded flags the rest), the void lock, the outcome lines, the refund status kept by the gift card step.
- Stock put back from `stock_taken`, recorded in `stock_returned`; Restore takes only that, so the switch off, untracked lines and marketplace-dropped lines take nothing again.
- Commissions: only `pending`/`payable` voided with the marker, paid stay, Restore only with the marker.
- Gift cards issued: date to yesterday from the same clock as `cancelled_at`, campaign paused, Restore by the note templates and resumed.
- The customer door: CSRF, owner check, setting, shipping gate by tracking number, guest refused, marketplace orders have user 0; the mail's gate and currency.

## What was left?
- Issues opened: Restore of an order whose money already went back (void, returned gift cards) makes it complete unpaid; the order screen's gift card notice after cancelling printed the order's figure with the base symbol (now in base: refund-amounts-base-currency.md).
- Known, not faults: the mail in the canceller's language (#11423), points not given back on Restore (`store-credit-points-take-back.md`).

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/order-cancel-gift-cards.md, docs/memory/commerce/refund-amounts-base-currency.md
