---
name: payment-refused-card-hunt
description: Bug hunt of a refused card at every place a card is taken (2026-12-31): checkout, widget, form fee, deposit, saved card, renewal, and the second try after it
module: payments
---

## What was fixed?
- Stripe (classic): a charge whose answer was lost read "The payment service could not be reached.", and the second press charged again (two charges of 54.13 for one order on the sandbox). Now "Please do not pay again…", a log line and an alert (`payment-stripe-key-refusal.md`).
- Stripe (classic): a certificate the library does not trust ended the checkout with an empty 500 page (`../core/stripe-classic-embedding.md`).
- iyzico: a page or a 3-D Secure payment that could not start, and a card that could not be saved, showed iyzico's words about the shop's keys; a start showed cURL's too (`payment-iyzico-refusals.md`).
- A form's fee and a booking's deposit: "If you have just paid… Reload this page" stood beside the bank's refusal of that same payment (`../designer/custom-form-payment-step.md`).
- A card saved without a payment, refused in words that are not the card's, read "The payment was not accepted." on a page that takes none (#23852, `payment-stripe-key-refusal.md`).

## What read clean, tried on the sandbox with a pretend Stripe?
- Express order, order preview, the designed checkout, a designed form's fee, at 1,440 and 390 px: declined, no funds, a code the site has no sentence for, a refused request, a refused key, a server error, the bank's step failed or left unfinished. What was typed and ticked stays.
- The second try: one order, one charge. An unfinished bank step is cancelled first; the same form posted twice at once gives one charge and two receipts of one order.
- Stock 1 and a gift card: after each refusal the hold is freed and the balance whole; paid once, both are used once.
- A subscription's first payment, a card saved with nothing charged, a renewal declined, one that asks for the holder ("Confirm the payment" in My Account) and one whose key is refused (it waits).

## Read in the code only?
- The booking deposit's own screen, PayPal, PayTR and iyzico.
- There is no payment link of an order or an invoice (`../erp/erp-not-built-on-purpose.md`).

## What was left?
- iyzico's direct payment with refused keys says "Payment failed. Please try again.": the owner's rule of 2026-11-10 for a code that is not a bank's.
- A Stripe payment whose answer stays unknown keeps no id on the order: a buyer who pays again against the sentence is charged again, until Stripe's message completes the order (`payment-lost-answers.md`).
- The other gateways without a driver (Authorize.Net, Sage…) still tell a lost answer as a refusal.

Tests: `tests/payment_stripe_key_refusal_test.php`, `tests/stripe_library_php85_test.php`, `tests/payment_iyzico_test.php`, `tests/form_payment_step_test.php`.

Related: docs/memory/commerce/payment-stripe-key-refusal.md, docs/memory/commerce/payment-drivers.md
