---
name: payment-return-keeps-customer
description: A payment return with nobody signed in completes the order for the account and contact it left with (submit_order.php), as the payment service's own message does
module: payment_return_customer
---

## Whose is the order when the sign-in ended while the customer was paying?
- The order keeps the `user_id` and `contact_id` it left with: `submit_order()` reads them from the order (`pg_payment_return_customer()`) when the request is a payment return and nobody is signed in. `pg_order_complete_from_payment()`, the way of the service's message, reads the same row, so both ways name one customer.
- Before, the paid order went to a guest with a new, empty contact: it was missing from the account's order list, and the reward points, the membership days and the folder access it sold were given to nobody (#20299, PR #20302).
- Architect (2026-12-24): nobody is signed in by it, and the page the customer lands on shows what a guest sees.

## What about the checkout page's auto-registration?
- An order that kept its account skips it on both ways. It would give the order to the account with the billing e-mail, to a new one, or to none when that address is not proven.
- A guest's order still goes through it on a return: the account found or opened by the billing e-mail gets the order.

## What if the order's contact was deleted during the payment?
- The account's own contact is taken; an account without one, or a guest's order, gets a new contact. Since #24034 the service's message does the same (`core/order-contact-gone.md`).

## What if the account was deleted during the payment?
- It is a guest's order on both ways, and a line that grants private access opens an account as for any guest.

## When does this not apply?
- A plain submit: a posted form never binds an order to an account nobody is signed in to. Only a return `pg_payment_return_gate()` let through counts.
- Somebody signed in: the order goes to them, as before. A guest who signs in while paying gets the order.
- Signing in to another account in the same browser starts a new visit (`pg_session_leave_account()`), so the return is refused and the order waits for the service's message, which completes it for its own customer.
- Signing out, or being signed out from another device, ends the whole visit with its cart: that return is refused too. An account disabled during the payment is the usual way a sign-in ends while the visit lives on.

## Tests
- `tests/payment_return_keeps_customer_test.php` runs the real blocks of `submit_order()` and the real `pg_order_complete_from_payment()` on a shop in memory.

Related: `payment-return-belongs-to-order.md`, `order-completion-from-payment.md`.
