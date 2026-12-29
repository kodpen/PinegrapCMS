---
name: erp-return-screen
description: Which invoice the return screen opens for (erp_return_refusal(): issued invoices only) and how it writes quantities and fits a phone (PR #5708), event tickets and goods not sent.
---

## Which invoices take a return?
- Only an issued invoice: `erp_return_refusal($invoice)` (`includes/erp/returns.php`) refuses a return document ("Only an invoice can be returned."), a draft ("A draft is not a document yet; issue it first.", the API's `invoice_is_draft` text) and a cancelled invoice. `add_erp_return.php` asks it before drawing or reading the form; `erp_invoice_return()` asks it too.
- Before PR #5708 (#5686) a draft took a return: numbered in `_DI`, the account credited for a debt it never had.

## How are quantities written?
- Shown with `erp_quantity_text()` (panel language separators). The preset in the box uses the store's decimal mark (`erp_decimal_comma()`) and no grouping, so `erp_quantity_in()` reads it back the same (a grouped `1.250` would read as 1.25).

## How does it fit a phone?
- Below `sm` the #, Already Returned and Unit price columns are hidden (`d-none sm:d-table-cell`); an earlier return shows under the description (`sm:d-none`). The Returning box stays in view at 375 px (#5693).

## What does a second press of Create the Return or Cancel do?
- It never gives back more than was sold: `erp_invoice_return()` locks the parent invoice (`SELECT ... FOR UPDATE`) inside its transaction and reads and builds the lines again there, so the second press sees the first one's `returned_qty` and is refused ("You cannot return more than was sold.") when the goods are no longer left.
- Before (order returns hunt, 2026-12-01), the lines were read before the transaction: a double click of a full return issued two returns, credited the account twice and brought the stock back twice.
- A partial return pressed twice while enough is left still makes two documents: nothing tells a second press from a second return.
- Cancel (`erp_invoice_cancel()`) locks the document the same way and asks "already cancelled" and "a return against it" again under the lock, so a double press posts one reversal and gives a return's quantities back once. Pinned by `tests/returns_hunt_2_test.php`.

## What does it say of an order's event tickets?
- Opened from an invoice whose order still holds valid tickets, it names how many and links to "Record a Return" on the order (`pg_return_erp_tickets_note()`, `includes/fn/return_tickets.php`): a return written here corrects the invoice alone, the tickets stay valid and their places taken. Before (#22781) nothing said so, and a school that came with fewer pupils kept its tickets and seats.
- Not after a refund or a return on the order (`back_order`, `refund` in the address): its tickets were dealt with there. The link shows only to who may open the shop's orders.

## What does it say of goods the order did not send yet?
- Architect (2026-12-29): the return of goods not sent is written on the order. A return invoice changes nothing there, so the units would still be picked, packed and counted against a pre-order limit, and the buyer would get the money and the goods (#23163).
- `includes/erp/return_unsent.php`: the screen counts them (`pg_orders_units_to_send()`, which stays as it is and reads no return invoice), says so and links to "Record a Return". Their quantity opens empty, or at what has left; shipping and surcharge lines open empty too. The form still takes a typed quantity: goods handed over with nothing recorded read as not sent.
- Not after a refund or a return on the order, not for a cancelled order, a service or a download, nor an order older than 90 days with nothing recorded.

Related: docs/memory/erp/erp-return-documents.md, docs/memory/erp/erp-number-input-and-display.md
