---
name: shop-desk-first-use-steps
description: Steps OL1 and OS1 of shop-desk-first-use: the Orders list's empty state, the order screen of a counter sale, what the cancel box says and the cancelled order's rows
---

## OL1: what does the Orders list say when its filters hide orders?
- `view_orders.php`. Order Type and Status (`complete_or_exported` at first, about line 109) are kept in the session.
- With no Order Type in the session the list opens on `any` (owner, poll 21, `workflow/decisions-made-product-140.md`): the default written at about line 113, with its comment. `ui/dashboard-list-links.md` calls the list's own default online orders and is corrected.
- One more count: the orders of the same dates and search with the Type and Status filters taken off, through the list's own WHERE builder (one bounded query, no new index).
- When it is higher than the rows shown, one line says so: "N orders of these dates are hidden by the filters." with the links "Show all types" and "Show every status", each offered only when it would add rows; both keep the dates and the search. On an empty table the line stands in the empty state; above a table with rows it is a quiet line.
- With no order at all in the dates the empty state is the look's (`ui/screen-composition-rules.md`): "Add order" for whoever may open the counter.
- Test: the pure function that picks the line and its links from (shown, without type, without status).

## OS1: what do the cards of a counter sale show?
- `view_order.php`, `includes/fn/order_view.php`; only for `orders.type = 'local'`, other types keep their rows.
- Customer card: "Walk-in customer" in place of "No contact" when the order has no contact; no "Opt-In" row (nobody is asked at the counter); the operator is not this card's "User": the order's own card names them "Sold by".
- Payment: what the sale recorded and no more. The worker reads `pg_local_order_complete()` (`includes/fn/local_order.php`) for what is written: with the ERP on, the receipts of the order's invoice (method, amount, a link for whoever may open the ERP); else "Paid at the counter".

## OS1: what does the cancel box say?
- The box (`#order-cancel-modal`) lists what `process_order_cancellation()` does to this order, a line only where it applies: the payment line it has today; "The customer gets an e-mail" or "No e-mail is sent" (`pg_order_cancellation_mails_customer()`); gift cards the order issued end; commissions are voided; event places are freed; for a line that took stock (`order_items.stock_taken`) "The stock is not put back: correct it by hand"; the ERP invoice line it has today.
- The stock line stands until `cancel-stock-put-back.md`, step CK3, puts a switch in its place; CK3 starts after OS1 has landed.
- The lines come from one function, `pg_order_cancel_effects()`, pure over the rows it is given and tested; the list's and the bulk cancel's confirm may read it later, this step wires the order screen only.

## OS1: what does a cancelled order show?
- A row "Cancelled" with the date and who cancelled (`cancelled_at`, `cancelled_by`; a marketplace's own cancel has no user); "Cancellation reason" is a row only when one was typed.
- A cancelled counter sale that was paid says under Payment: "Paid at the counter: give the money back by hand."; with the ERP on it names the receipt, which stays.

## What do both steps keep?
- No schema change, no change to what a cancel does: OS1 changes words and rows only. New texts through `lang()` and `php tools/tr_add.php`.
- Each opens its screen on a sandbox, wide and phone, and fills the PR's "Screen check"; what it meets on the screen it fixes.
