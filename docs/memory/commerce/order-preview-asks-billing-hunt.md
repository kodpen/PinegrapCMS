---
name: order-preview-asks-billing-hunt
description: Bug hunt of the Order Preview that asks the buyer's details on a site without a billing page (2026-12-31, #23960): another person's title and company, details lost on an early return; clean, left
module: order_preview_billing, order_billing
---

## What was hunted?
- The billing block of the classic Order Preview (its layout file) on a sandbox without a billing page, as guest, signed-in buyer and staff signed in as a customer; the designer's widget was only read.

## Whose title and company does an order for somebody else carry?
- None. A signed-in buyer who types another person's name gets no salutation and no company from the own contact: the page does not show them, so nobody could take them off. Before, the order of Jane Doe said "Mr." and the company of John Smith.
- What a refused purchase took before the name was changed is given back (`$_SESSION['ecommerce']['billing_from_contact']`). A contact that names no person still gives its company. The names are compared without letter case and spare spaces.

## When were the typed details lost?
- When Purchase Now came back before `submit_order()` read the fields: a gift card code sent with the purchase (lost at the next load of the page), a gift card line without its recipient, a recipient whose shipping is asked again. They are kept now, unchecked, as "Apply" keeps them (`pg_order_preview_billing_keep()`).

## What read clean? (sandbox, 2026-12-31)
- A taxable line added or taken off in another tab; three presses at once make one order; a page drawn before the update; empty, too long, impossible and array values.
- An offer for a first order and a product limited per customer, with the same address in other letter case; a gift card that covers all or leaves a cent.
- One recipient, changed after a refused purchase; shipped and not shipped goods together; a subscription.
- A card service that cannot be reached, then an offline payment with another name; signing in with details typed.
- An Arabic address (`/ar/`), a euro and a yen market, an address without tax; the legal documents opened from the page hold what is typed.
- The billing page put back and taken off again while the page is open; staff signed in as a customer (the customer's contact stays).

## What was left?
- A billing page put back while the page is open: what was typed is asked again there.
- Not tried: a refused 3-D Secure and PayTR (`order-preview-asks-billing-widget.md` has them), bookings, tickets, pre-orders, VAT numbers, the invoice made automatically, the abandoned cart reminder, the storefront API beside the page.

Tests: `tests/order_billing_test.php`, `tests/order_preview_billing_test.php`.

Related: docs/memory/commerce/order-preview-asks-billing-rule.md, docs/memory/commerce/order-preview-asks-billing-widget.md, docs/memory/commerce/order-without-billing-page-hunt.md
