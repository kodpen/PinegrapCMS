---
name: pressed-twice-hunt
description: Bug hunt of an action done a second time (2026-12-22): pressed twice, sent again after Back, the answer reloaded, two requests at once; what was fixed, what read clean, what was left
module: duplicate_once, form_saved_once, order_sent_again
---

## How is a create form saved once when it is sent again after Back?
- Before: Back after Create brought the filled form back, and pressing Create again made a second gift card, transfer or expense. The submit guard only covers a few seconds on one page.
- `includes/fn/form_saved_once.php`: the form carries `pg_form_saved_once_field()`, a key made per opened form. `pg_form_saved_once_open('<screen>')` runs after `validate_token_field()`; `pg_form_saved_once_remember('<screen>', $url, '<liveform>')` runs right before the redirect of a successful save.
- The same key with the same values leads to the saved record with "This form was saved already, so nothing was saved again. To add another one, open an empty form." The same key with changed values saves; an empty form has a new key.
- The browser keeps the key in `history.state`, so a form fetched again on Back has its first key and a reload a new one. The session keeps the last 20 forms.
- Used by: Add Gift Card, Add Contact, Add Campaign, Add Calendar Event, and the ERP till, transfer, expense, receipt, purchase order, invoice, quote and delivery note screens, Add Submitted Form, Import Submitted Forms, Cheques and Add ERP Account. A form that ends on its own screen (a document's mail, a count's scan, a form's reply, a stock transfer) uses `pg_form_saved_once_answer()` (`answer-lost-sent-again-hunt.md`). Issue store credit uses `find`/`keep` in `pg_credit_staff_post()`.
- A new screen whose create makes money, stock or a mail takes the same three calls and joins the list in `tests/form_saved_once_test.php`.

## How is Duplicate kept to one copy?
- `includes/fn/duplicate_once.php`, called by the `duplicate_*.php` files: a second press of the same Duplicate shortly after opens the copy already made.

## What happens when a placed order's checkout is sent once more?
- Before: one order, but the second answer said "There are no items. The order cannot be submitted."
- `pg_order_sent_again_receipt()` (`includes/fn/order_sent_again.php`) runs in `express_order.php` and `order_preview.php` before `submit_order()`: an empty cart, and a form whose total is the total of the order this session completed, lead to that order's receipt. Any other empty cart still gets the error.

## Which writes were raced by two requests?
- One order got three delivery notes and one note three draft invoices. `erp_waybill_create()` and `erp_waybill_invoice()` now take a named lock (`erp_start_lock()`) and check again inside it.
- PHP runs one session's requests one after another; a real race needs two people, an API token, a webhook or a job.

## What read clean?
- Driven: Add Product (name taken), Add Contact Group, a key code, an offline order (stock taken once), a removed cart line, and two runs at once of `job.php`, the overdue, recurring payment and mail jobs.
- Read: quote to invoice (`FOR UPDATE`), reorder, newsletter confirmation, shipment import, late fee, the jobs under `pg_cron_claim()`.

## What of a site form and a comment sent again after Back?
- Both are stored once: a site form by `pg_form_drawing` (`designer/custom-form-sent-once.md`, #18144), a comment by its text (`form-saved-again-after-back.md`).

## What was left?
- Not tried: a real card payment.
- The three check-then-insert writes left here (sign-up, volunteer application, survey row) did double and take a lock since #23257; a booking, an event's place, a quiz and a flow run by hand are in `answer-lost-sent-again-hunt.md`.
