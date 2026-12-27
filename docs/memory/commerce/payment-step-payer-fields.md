---
name: payment-step-payer-fields
description: The payment step of a deposit and a form's fee has its own list of ways and asks for what a way needs and the order lacks: iyzico's name and address, prefill, no scripts [decision]
module: form_payment_buyer
---

## Why does the payment step not copy the checkout's list?
- Architect (2026-12-27): the step of a booking's deposit and of a form's fee has its own list. A built-in way is offered only where the step can ask for what it needs; a way whose needs it cannot meet is left out, never offered and then refused.
- The checkout has an address form before the payment; a deposit's order knows only the name, e-mail and phone. iyzico refuses a payment without the payer's surname, address, city and country.

## What does a way need?
- `pg_form_payment_needs()` (`includes/fn/form_payment_buyer.php`, one map for both doors): Pay With Iyzico: first and last name, e-mail, address 1, city, country, and the state and zip code where the country has them. A new way with needs is added there.
- PayTR refuses an empty address too (its documentation, not tried): it is in `pg_form_payment_left_out()` until its needs are in the map.

## How are the fields asked?
- `pg_form_payment_buyer_html()` draws only what the order's `billing_*` columns lack, under one line that says who needs it. Beside other ways they show while that way is chosen.
- `pg_form_payment_buyer_ask()` runs in both charges after an earlier payment was asked about and before `authorize()`: checked by the checkout's own functions, written to the order's `billing_*` columns alone; never onto the booking or the contact.
- Once written they are not missing, so a refused payment tried again asks nothing.
- A posted field the order already has is ignored.
- Without scripts the fields stand there optional and the server asks for them.

## Whose address is filled in?
- A signed-in customer's own contact, when the order is theirs. Never one found by an e-mail typed in the form: a guest typing a customer's address sees empty fields.

## Where does the visitor of a form meet them?
- After Submit: the record is saved, then the payment alone ("Your submission is saved. Complete the payment to send it.") asks. The form's own fields may have filled the contact's address: then nothing is asked.

## Which city does iyzico get?
- The driver sends the state as the city, as always; the city itself where the country has no states (`pg_payment_iyzico_buyer()`), for the checkout too. Before, such an address went out with an empty city.

## Could the checkout use the same rule?
- `submit_order.php` checks its billing fields inline; it could later call `pg_form_payment_missing()`.

## Tested?
- `tests/form_payment_step_test.php`, `tests/payment_iyzico_test.php`. Sandbox with a stand-in for iyzico, 1440 and 390 px, light and dark, with and without scripts. Not iyzico's own test page.

Related: docs/memory/commerce/booking-deposit-gateway-return.md, docs/memory/designer/custom-form-payment-step.md
