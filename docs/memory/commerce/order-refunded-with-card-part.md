---
name: order-refunded-with-card-part
description: When an order reads "Refunded", "Partially refunded" or "Paid": the payment and the gift card part count together; pg_order_refund_state(), its SQL twin and its readers (#20425)
module: order_refund_state
---

## When does an order read "Refunded"?
- Architect (message 5321, point 5): when what was paid came back whole, the payment and the part gift cards or store credit paid. `orders.total` and `orders.refunded_amount` hold payment money alone, so `refunded_amount >= total` does not say it.
- "Partially refunded": some of either came back. An order cards paid whole (`total` 0) reads "Paid", and "Refunded" once the cards' part is back; before #20425 it had no payment pill. A free order still has none.
- What the cards gave and what is still owed of it: `gift-card-part-owed.md`. A card that failed at checkout gave nothing and holds nothing back.
- `refund_status` `refunded` (a void of an order no card paid, "Mark refund as processed") writes no amount and counts as all of it: such a cancelled order read "Paid" on View Order while My Account said "Refunded".
- An order cancelled before its payment came waits for no payment money: with the cards' part back it is Refunded. Without `paid_at`, or for an old transfer nobody knows of, the payment counts as made.

## Where is the rule?
- `includes/fn/order_refund_state.php`: `pg_order_refund_state($order)` gives `refunded`, `partly` or `''`; `pg_order_refund_state_sql()` is its twin over the `orders` row (table name `orders`, no alias).
- The row needs `gift_card_redeemed` and `gift_card_owed`: `pg_order_refund_cards_select_sql()` in a select, `pg_order_refund_cards_of($id)` for one order. Missing keys count as no cards.
- Both sides of each comparison are in one unit, so no currency is converted.

## Who reads it?
- View Order's pills and the Orders list (`pg_order_view_states()`), the list's search word (`pg_order_page_list_payment_word_sql()`), My Account's notice (`pg_order_page_refund_words()`), the designed order page's refund status (`pg_sw_entity_order_read()`), a form's fee (`pg_form_payment_ended_sql()`), the commission badge.

## Who stays on payment money, and why?
- Figures, not words: `pg_customer_value_order_counts()` and its product twin, the referral reward, the sales reports, the "Total Refunded" line. Not the ERP's profit figures: their revenue holds the card part, so its refund comes off (`erp/erp-order-profit-rates-revenue.md`); "Net Total" also takes off goods credited on return invoices (`customer-value-return-invoices.md`).
- The API's order gives `refund_status` and `refunded_amount` as stored. Restore has its own rule, `pg_order_refunded_in_full()`.

Test: `tests/order_refund_state_test.php` (both twins on the same rows).

Related: docs/memory/commerce/gift-card-part-owed.md, docs/memory/commerce/order-gift-card-owed.md, docs/memory/commerce/orders-list-columns.md
