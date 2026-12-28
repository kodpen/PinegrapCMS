---
name: account-opening-one-answer
description: With "Do not say whether an address has an account" on, what a form and the checkout that open an account say: one sentence for every address, nobody signed in, the link in an e-mail of its own
module: account_opening
---

## What does a form or an order do while the setting is on?
- `includes/fn/account_opening.php`, loaded by `require_once` where it is asked. The account is opened, the order belongs to whom it belongs with the setting off, and what it gives is given. The form's record names no account until its link is used (`form-record-says-no-account.md`).
- Nobody is signed in and no cookie is set. The set password link goes by an e-mail of its own after the answer (`pg_account_opening_hand_over()`), never in the sender's copy or the receipt.
- The session keeps `pg_account_opening_note()` for every address: no address, no account. The page tells it once, as a kiosk's note.
- The sentence: `pg_account_opening_sentence()`, "If we opened an account for your e-mail address, the link to set your password is in a separate e-mail to that address." In the form's message, the confirmation pages, the sender's copy, the receipt page and the customer's receipt e-mail.
- It wins over kiosk mode, whose own sentence says that an account was opened.

## Who is answered so?
- `pg_account_opening_quiet()`: the setting is on and the visitor has no panel access. Staff, a customer they order for included, see the account as before.
- A form asks `pg_account_opening_form_quiet($address)`: a signed-in visitor's own address is answered as before. A form without auto-registration says nothing.
- An address over its daily limit gets the sentence too.

## What about the form's next page?
- One that only those who signed in may open gives way to the form's message, in `custom_form.php`, the paid form's return, the classic form and the widget: `pg_form_account_page_shut($page_id, $form_page_id)`, for forms with auto-registration.
- The record names no submitter to the visitor who has just sent it signed out (`pg_account_opening_record_shown()`).

## What does the receipt leave out?
- `pg_account_opening_same_receipt($order_id)`: true for the customer's copy of a guest's order, and for the page unless the order's own account is signed in. Then no member line (`pg_order_receipt_notes()`), no "not open yet" or ended access (`pg_order_access_line_messages()`; the products' own messages stand), and no button to the order in the e-mail.
- `pg_account_opening_order_mail()` tells the billing address what was left out, once an order: the new account's link, the member number and where the membership opens, or that what was bought is not open yet. None when there is nothing. It is drawn after the lines gave their days: `pg_order_receipt_before_lines(true)`. No hourly limit: an order already sends its receipt, and this holds what only that order gave.
- The store's copies are sent apart and name a new account.

## Who hands it to a completion?
- `submit_order()` and `pg_order_complete_from_payment()` pass `pg_account_opening_order_entry()` as `new_account` for a guest's order, whether or not it asked for an account (`asked`). The latter asks the setting alone: the service's request has no visitor. Its order leaves no note in a session, so the receipt page says no sentence for any address.
- An order whose customer was signed in when it left for the payment page is answered as before.
- "We received your payment" (`order_paid_mail.php`) is not part of it: it goes to the buyer later and names the number.

Tests: `tests/account_opening_test.php`.

Related: docs/memory/core/account-existence-doors.md, docs/memory/core/form-account-shared-device.md, docs/memory/commerce/order-completion-account.md, docs/memory/commerce/order-access-account.md
