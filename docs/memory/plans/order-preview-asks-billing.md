---
name: order-preview-asks-billing
description: Plan OPB: on a site without a billing page the Order Preview asks the buyer's name, e-mail address, phone and, where something needs it, the address; decisions and steps
priority: 4
---

## Why?
- A site without a page that takes the billing details sells from its Order Preview: `submit_order.php` counts the billing as complete there, and nothing asks the buyer anything.
- Tried on a sandbox, a guest with a 50.00 cart of goods not shipped (2026-12-31): tax 0.00 where the billing page gives 4.13; a product limited to 1 a customer sold in two orders running; a code good for one use took 5.00 off both; cash on delivery with the SMS code could not be placed; iyzico and PayTR (stand-in services) were sent no name, e-mail address, phone or address.
- Owner (2026-12-31, `workflow/decisions-made-product-492.md`): the Order Preview asks, before 2026.11.0 is cut.

## What is decided? (architect, 2026-12-31)
- Only where the site has no page that takes the billing details (`pg_checkout_billing_page_id()`). Every other site reads and posts as before; a test says so.
- Asked and required: e-mail address, first name, last name, phone. The order's own values start the fields, else the signed-in buyer's contact (`pg_bi_start_values()`).
- The address is asked only where something needs it: `order-preview-asks-billing-screen.md`.
- One set of rules: the sentences and required marks are `pg_order_billing_missing()`'s, the write is `pg_order_billing_write()`. No second validator, no new column.
- The block is posted with the page's own button. `submit_order()` writes it before every check that reads the buyer (limits a customer, one-use codes, the payment), and no longer counts the billing as complete by itself there. A payment's return is not held up.
- The tax follows the address before the buyer pays: taken at render on the address the fields start with, as the Express Order page does (`commerce/express-order-tax-address.md`); a changed address goes the page's "total has changed" way. No live script in these steps.
- The order and its contact end as the same cart sent through a billing page leaves them, column by column, but for what this block does not ask.
- Not asked there: marketing mail (`commerce/order-opt-in-nobody-asked.md` stands), custom billing fields, tax number, PO number, referral source. A site that wants them adds a billing page.

## Which steps are there?
The plan's holder marks lines `free`; a line without the word waits. Red tests first; both steps read the screen file and `commerce/order-without-billing-page-hunt.md`.
- OPB1 (M) `free` once #23847 has landed. The rule and the classic page: what is asked as a pure function with its tests; `submit_order()` reads, checks and writes the block and takes the tax again; `get_order_preview.php` draws it. On a sandbox the hunt's cart shows 4.13 tax before payment, the second order of a limited product and of a one-use code is refused, and the two orders are held against each other column by column. Screen check.
- OPB2 (M) `free` after OPB1: the designer's Order Preview widget draws the same block from the same function; cash on delivery with the SMS code, iyzico (with 3-D Secure and Pay With Iyzico) and PayTR tried with stand-in services, the request's buyer fields counted. Screen check, and the page's speed with and without the block.
- OPB3 (S) after OPB2, by the architect: the lasting lines to `commerce/`, the hunt's file corrected, the user documentation's line, these files deleted.

## What may no step do?
- Ask anything on a site that has a billing page, or change that page.
- Add a field the billing page does not have, or a rule of its own for one it has.
- Take the tax on an address the buyer has not seen on the page.
- Use a real payment key; a service's own refusal of an empty field stays "not tried".
