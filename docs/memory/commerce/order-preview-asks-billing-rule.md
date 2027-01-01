---
name: order-preview-asks-billing-rule
description: The Order Preview of a site without a billing page asks the e-mail address, name, phone and, where needed, the address: what, how it is checked and written, the tax, pages drawn before (#23872)
module: order_preview_billing
---

## When does the Order Preview ask the billing details?
- Only where the site has no page that takes them (`pg_checkout_billing_page_id()` is 0) and the cart holds a line. Before, such a site sold with no name, e-mail address or phone, and took no tax on goods not shipped.
- `pg_order_preview_billing_columns()` (pure): e-mail address, first name, last name, phone, always; the address where a taxable line is not shipped while the site takes tax, or where a payment service on for the page is sent the address and the order has not exactly one recipient.
- The services sent the address: a card with Authorize.Net, ClearCommerce, First Data, PayPal Payflow Pro, PayPal Payments Pro, Sage or iyzico; Pay With Iyzico; PayTR. Stripe and PayPal get the e-mail address alone.

## Which pages draw the fields?
- The classic page, with the system layout and with a layout file. A layout file needs no change: it is given a mark as `$billing_first_name`, and `pg_order_preview_billing_into_layout()` puts the fields there, under the file's own "Billing" heading; a file without that block gets them before the purchase button.
- The designer's Order Preview widget: `order-preview-asks-billing-widget.md`. `submit_order()` takes the details from every order preview, whether or not the page posted `billing_asked`: a page drawn before the update posts none. The field is still read where the billing step was already done, and by the "Apply" and store credit buttons.
- `pg_order_preview_billing_open()` gives the asked columns and fills the form (`order_preview`); any screen can draw from it.

## How is the tax right before the payment?
- The page writes the country and state its fields start with on the order (`pg_order_under_payment_bill()`), then takes the tax. A guest starts with the store's default country, a signed-in buyer with the contact's address, which goes before a country written while the page was drawn.
- A changed address that raises the total comes back with "the total has changed". Instalments (iyzico) skip that check, but not in the round the address moved.

## What does submit_order() do with them?
- `pg_order_preview_billing_take()` checks and writes them (`pg_order_billing_missing()`, `pg_order_billing_write()`) before every check that reads the buyer; a refusal goes back to the page at `#order_preview_billing`.
- A page drawn before the update posts none of them: it comes back with the fields and the sentence of an incomplete billing step. Nothing is written or charged.
- A payment's return is never held up, also for an order sent to the payment before the page asked.
- One recipient and no address asked: an empty billing address takes the recipient's, and follows it when it is changed after a refused submit (`$_SESSION['ecommerce']['billing_from_recipient']`). Never the name, e-mail address or phone.
- "Apply" (gift card) and the store credit button keep what was typed (`pg_order_preview_billing_keep()`); so does a purchase that comes back earlier (`order-preview-asks-billing-hunt.md`).

## What does the contact take?
- A guest's contact takes the block; an answer nobody was asked (salutation, company, lead source, an address) keeps the contact's own. A signed-in buyer's contact changes only where it names nobody or has no phone: no box asks "Update my contact info".
- Column by column against the billing page (sandbox, guest, offline payment, 2026-12-31): the same but for `opt_in` (nobody is asked), the empty company, fax, PO number and salutation (NULL, not ''), and the address where none is asked. (confirmed 1, 2026-12-31)

Tests: `tests/order_preview_billing_test.php`, `tests/submit_order_incomplete_step_test.php`.

Related: docs/memory/commerce/order-without-billing-page-hunt.md, docs/memory/commerce/checkout-incomplete-step-page.md
