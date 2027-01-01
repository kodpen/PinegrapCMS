---
name: order-restore-says-missing
description: What Restore Order says it could not give back, before and after: units missing in stock, the booking that stays cancelled, the subscription; one list of sentences for View Order and the Workspace
module: order_restore_said, order_restore_stock, stock_sales
---

## Which sentences does a restore say, and who builds them?
- One function gives them for the question and for the answer: `pg_order_restore_sentences()` (`includes/fn/order_restore_said.php`, PR #23945). In order: stock, event places, booking, subscription, pre-order limit; after the restore also the key code, the withdrawal and the e-mail that could not be sent.
- Each row has its `kind`, whether it is a `warning`, `text` (plain) and `html`. Only the subscription's is a notice. A screen that restores reads this list and builds none of its own.
- Before, nothing on View Order said that units were missing (only the Site Log and the line's "Taken from stock") or that the booking stays cancelled, while the customer was mailed "You do not need to order again" (#23933).

## Where do the figures come from?
- `pg_order_restore_preview()` reads what the restore would meet now: the question's figures. `pg_order_restore_cancelled()` reads it under the order's lock before it writes and hands it on as its fourth argument, `$found`; the stock in it is then what `pg_order_stock_take_again()` really got (`products`), so a unit sold between the question and the click is named.
- The stock's part stands in `includes/fn/order_restore_stock.php`, which `order_restore_said.php` loads: only a restore needs it, and `functions.php` has no room left (`platform/request-memory-limit.md`).

## What is said of the stock?
- Question: "5 units are taken from the stock again, as far as it holds." and, for each product with too few, "Lamp: 3 asked, 1 in stock now."; the only product short: that sentence alone. Answer: "Lamp: 3 asked, 1 in stock at the restore."; stock enough: nothing.
- A product on several lines or in a bundle is one row. Units the sale itself did not find are not asked again and not counted (`order-stock-taken.md`).
- With stock locations the figure is the order's location's, named behind the product; one closed to sale: "3 asked, none taken: Depot is closed to sale."

## What is said of the booking?
- "The booking stays cancelled: <service · time>.", with a link for who may open it. A booking kept at the cancel stands: nothing is said.

## Does the customer's e-mail wait for staff?
- No. It goes inside the restore; the question before it is where staff read the shortage. What it says is missing: `order-restored-mail-missing.md`.

## What of the Workspace?
- The order's change out of Cancelled says the same list, a sentence a line (`ws_change_write_order()`, #23933). `names` of a row gives the records it names beside the order: product, calendar event, booking, subscription; each reader reads it by their own right (`workspace-change-said-by-right.md`), else one general line.
- Before, it had a list of its own, without the missing stock, the booking, the subscription and the e-mail that could not be sent.

## What does the ERP do at a restore?
- Nothing; tried with it on (2026-12-31). Clean with the invoice untouched, and with the invoice cancelled first (invoiced again, its receipt closes the new one). An invoice returned in full, or money paid back from the ERP card, is not seen by the restore: issue #23946.

Tests: `tests/order_restore_said_test.php`.

Related: docs/memory/commerce/order-restore.md, docs/memory/commerce/event-places-restore-note.md, docs/memory/commerce/order-cancel-subscriptions.md, docs/memory/commerce/booking-deposit-given-back.md
