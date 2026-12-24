---
name: express-order-system-layout-boxes
description: The billing boxes of the express order page's system layout (get_express_order.php): their widths follow the columns, and it asks the tax number and the tax office (#18676, PR #18719)
module: vat_checkout, address_lengths
---

## How wide are the billing boxes of the system layout?
- As their columns: first and last name, company, city and phone 50, e-mail 100, both address lines `pg_address_line_length()`; the recipient's address lines too.
- Symptom fixed: they stopped at 20 or 30 characters without a word, so the order and the invoice carried half a company name (#18676).

## Does the system layout ask the tax number?
- Yes, after Email: Tax number (VKN / TCKN on a Turkish store) and Tax Office, as the shipped layout file and the billing information page do. `pg_vat_tax_boxes_prepare()` runs before the form is built: a signed-in customer's own number and office are filled in, a guest and staff seeing the page as a customer get empty boxes.

Tests: `tests/classic_checkout_button_and_boxes_test.php`.

Related: docs/memory/commerce/address-text-lengths.md, docs/memory/commerce/company-buys-hunt.md
