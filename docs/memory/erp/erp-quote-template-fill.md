---
name: erp-quote-template-fill
description: What "Fill the lines" of a quote template does with a product deleted since the template was kept, and what it does not do (currency, the account's own prices).
---

## What happens to a product deleted since the template was kept?
- "Fill the lines" on Add Sales Quote lets it go (`erp_quote_template_lines_known()`, `includes/erp/quote_templates.php`): the line keeps its description, quantity and price, `product_id` becomes 0, and a warning counts the lines that lost their product.
- Before, the quote, and the invoice made from it, carried the gone product's id while the product box stood empty.
- The stored template is not rewritten; only the lines filled into the quote change.

## Which currency are a template's prices in?
- None is kept: the prices fill as they were saved, whatever the quote's currency (`erp-quote-templates.md`: a template keeps lines only). A template kept from a TRY quote fills 1.500,00 into a USD quote as 1,500.00.
- Open, with the architect: keeping the currency in `form_data` and warning or converting on a fill would change what a template keeps (#13176).
- Options put to the architect (#13176): A) keep the currency in `form_data` and leave the unit price empty on a fill into another currency, as the line editor does for a product picked in another currency; B) keep it and only warn; C) convert with the quote's rate. Templates kept before carry no currency and fill as today under each.

## Are the account's own prices laid over a template's lines?
- No: the template's unit prices and discounts stand, even for an account with prices of its own (`erp-account-prices.md`). The line editor applies the terms only when a product is picked.

Related: docs/memory/erp/erp-quote-templates.md, docs/memory/erp/erp-account-prices.md
