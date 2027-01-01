---
name: order-cancel-box-effects
description: The order screen's cancel box lists what process_order_cancellation() does to the order, a line per effect that applies (pg_order_cancel_effects()); the Cancelled rows
module: order_view, order_cancel_box
---

## What does the cancel box list?
- Under "Cancelling this order:", a line only where it applies, in the order the cancel takes its steps: the payment line (by `pg_order_cancel_payment_plan()`: void, manual by transfer or provider, partly or fully refunded); what gift cards and store credit paid (`order-cancel-card-parts.md`); "The customer gets an e-mail." or "No e-mail is sent.";
- then the gift cards the order issued that stop working; each used one with what was spent from it (`pg_order_refund_cards_spent_texts()`, the refund box of an amount too; neither is held back, architect 2026-12-25);
- then the affiliate commission voided; a line for each folder whose access ends or gets shorter; the membership days taken back (`order-cancel-membership-days.md`); the event places freed; the ERP invoice that stays. The stock has a switch under the list (`order-cancel-stock.md`).
- A bought label whose parcel has not left is named by its number, a link to its address's Shipping Labels: nothing cancels a label by itself (architect, 2026-12-25, #20664).
- The mail line follows the cancel's own gates: `ECOMMERCE_CANCEL_EMAIL_NOTIFICATION`, `pg_order_cancellation_mails_customer()` (no marketplace order), a billing address with `@`, `EMAIL_ADDRESS` set.
- Event places: tickets on, `CALENDARS`, a line of a date with `reservations` and `limit_reservations` (as `pg_order_event_places()`).

## What does the box say of folder access? (#23989)
- `pg_order_cancel_folder_effects()`, by the cancel's plan (`pg_order_folder_access_back()`), in the refund box's words, before the membership's line; an end already past is "ends now".

## Who reads the reason?
- The customer: in the cancellation e-mail and on their order's page. The box says so under the reason, not for a marketplace order.

## What does the invoice line say of an invoice of several orders?
- That the invoice also stands for other orders, that cancelling this order does not change it, and that a return invoice takes this order's lines back. Its document card never offers to cancel such an invoice (`erp/invoice-several-orders-returns.md`).
- An order alone on its invoice keeps the sentence that offers the cancel. Staff who issue no invoice read who does: `order-invoice-kept.md`.

## Where is it built?
- `pg_order_cancel_effects($facts)` (order_view.php), pure; view_order.php prints each line. Each line is a `lang()` argument with a `key` (`payment`, `card_part`, `credit_offer`, `label`, `mail`, `gift_cards`, `gift_card_spent`, `commissions`, `folder`, `membership`, `event_places`, `invoice`): a new effect is one more fact and one more block.
- Values put into a line (service name, amounts in the order's currency, invoice number) are HTML escaped by the caller.
- Only the order screen reads it. The box's foot: "Close" (`pg-button-quiet`) and "Cancel Order" (`pg-button-danger`).
- Tests: `tests/order_cancel_effects_test.php`; `tests/refund_amounts_currency_test.php` checks the amounts use `$order_amount(`.

## What does a cancelled order show?
- Order Information: a row "Cancelled" with `cancelled_at` and "By <username>" from `cancelled_by` (none when 0: a marketplace's own cancel, the unpaid transfer sweep); "Cancellation reason" is a row only when one was typed (before, a "-" reason row carried the date); "Stock put back" only when the cancel put units back (`order-cancel-stock.md`).

Related: commerce/order-cancel-box-money.md, commerce/order-cancellation-flow.md, commerce/order-cancel-refunded-payment.md, commerce/counter-sale-order-screen.md

## What does the Orders list say of a used gift card? (#22883)
- Its Cancel and Cancel Selected show no such box, so the outcome carries one warning: the orders whose sold cards were used and the sum spent (`pg_order_cancelled_cards_spent()`). Before, the list asked staff to return the whole amount and named no used card.
