---
name: gift-card-short-awaiting-payment
description: An order whose gift cards gave less than asked at completion keeps the amount in orders.gift_card_short and waits as Awaiting payment until the store records it; paid_at is never changed for it
module: ecommerce, order_completion
---

## What happens when the gift cards give less than asked at completion?
- Owner (2026-12-15): the order waits as awaiting payment ("Ödeme bekleniyor olarak beklesin", schema decision 69). It stays `complete`; the "Gift card error" mail stays.
- `pg_order_complete_gift_cards()` computes the shortfall with `pg_order_gift_card_short_amount($required, $redeemed)` (pure, minor units, never below 0), writes it to `orders.gift_card_short` (2026.11.0, step 11.0.325, `INT UNSIGNED` default 0) and returns it. Cards, store credit and Givex alike; a base move's rounding does not wait (`base-currency-move-card-rounding.md`).
- Architect (2026-12-15): `paid_at` is never set to 0 for it. Its money arrived; the cancel plan, refunds, callbacks and `job.php` read `paid_at` unchanged.

## How is the wait read?
- `pg_order_awaiting_payment()` = `pg_order_payment_not_arrived()` (bank transfer or a pending method with `paid_at` 0) or `pg_order_gift_card_short_waits()` (complete or exported; the goods not all back: `order-rest-goods-back.md`). `pg_order_payment_pending()` reads only the first, so a Stripe payment that arrived is not shown as pending on Stripe.
- SQL: `pg_order_gift_card_short_waits_sql()`; paid-order paths add `pg_order_gift_card_short_none_sql()` beside theirs; `pg_order_gift_card_short_select_sql()` reads 0 before the upgrade.
- Readers: the orders list (filters, menu count, pills), the contact's orders, the order screen and print, the customer's order widget, the API's `awaiting_payment`, the ERP invoice picker.

## What waits like a bank transfer?
- Picking (`pg_pick_waiting_addresses()`), packing, the automatic label (`pg_shipment_label_auto_candidates()`), review requests and verified purchases (`pg_review_bought_sql()`), the automatic ERP invoice (`erp_auto_invoice_decision()` answers `unpaid`).
- The form record's fee and the booking deposit (`pg_form_payment_mark_paid_query()`, `pg_booking_deposit_mark_paid_query()`) and the accounting sync: `pg_order_complete()` runs them after the gift cards, only when paid in full; their SQL also refuses a shortfall.
- The ERP invoice's payment date still follows `paid_at` (`pg_invoice_order_form_created_notice()` reads `pg_order_payment_not_arrived()`).

## How does the wait end?
- Payment Received on the order screen, and Record an offline payment on a form record, call `pg_order_record_payment()`. One press records one payment, the one `pg_order_record_payment_plan()` (pure) names: the shortfall first. The Site API names the part (`api/api-order-payment-and-refund.md`).
- The shortfall: `pg_order_gift_card_short_paid()` sets the column to 0 (over the amount read) and moves `last_modified_timestamp`, keeps the amount in a record row (`gift-card-rest-paid-record.md`), logs "Order (#n): the payment of X the gift cards did not cover was recorded." and runs `pg_order_paid_steps()` when `paid_at` is set. `paid_at` stays.
- A transfer or pending payment of the same order still waits; a second press records it (`pg_order_mark_paid()`).
- `pg_order_mark_paid()` (also the service callback, the ERP receipt) runs the paid steps only while the column is 0.
- The amount is in the order's currency: the pill (`pg_order_gift_card_short_label($order)`), confirm text, print note and log line write it with `pg_order_money()`; the "Gift card error" mail and its log line with the order's `pg_order_money_symbol()` (fifth argument of `pg_order_gift_card_error_message()`).
- The automatic label wants `paid_at` within 3 days; later: Create Label.

## What does a cancellation do?
- As every cancellation (`order-cancel-gift-cards.md`): the payment is voided or flagged by `paid_at`; what the cards gave and what was paid in their place is owed, not put back by itself.

Test: `tests/gift_card_short_test.php`. Related: `redeem-partly-spent-card.md`, `gift-card-use-at-submit.md`.
