---
name: erp-quote-template-fill
description: What "Fill the lines" of a quote template does with a product deleted since it was kept, with prices kept in another currency (#13176), and that it does not apply the account's own prices.
---

## What happens to a product deleted since the template was kept?
- "Fill the lines" on Add Sales Quote lets it go (`erp_quote_template_lines_known()`, `includes/erp/quote_templates.php`): the line keeps its description, quantity and price, `product_id` becomes 0, and a warning counts the lines that lost their product.
- Before, the quote, and the invoice made from it, carried the gone product's id while the product box stood empty.
- The stored template is not rewritten; only the lines filled into the quote change.

## Why did "Fill the lines" leave the boxes as they were?
- The form's lines come back from the session as `lines_packed` (`erp-document-lines-one-field.md`), which took the template's place when the quote was drawn: the notice said the lines were filled and the typed rows stood there. The fill empties that field now (`add_erp_quote.php`); a screen that writes `lines` itself does the same.

## What happens to prices kept in another currency than the quote's? (#13176, PR #13495)
- `erp_quote_template_fill_prices()` (pure) compares the template's `currency` with the quote's (the main currency when FX is off or none is chosen).
- Same currency: the lines fill as kept.
- Another currency: every unit price box comes empty; quantity, unit, description, discount, VAT, second tax and withholding fill as kept. One warning names the template's currency and how many prices were left empty. The line editor's rule for a product picked in another currency (`erp-account-prices.md`).
- No currency recorded (an old template, or one written by the API without it): prices fill as they are; on a quote outside the main currency a warning asks to check them. Saving it again under its name records the currency.
- Architect (2026-12-05): empty, not converted (a converted price is not the agreed one) and not filled with a warning only (a wrong amount in a quote that can be sent was the defect). Before, a TRY template filled 1.500,00 into a USD quote as 1,500.00.

## Are the account's own prices laid over a template's lines?
- No: the template's unit prices and discounts stand, even for an account with prices of its own (`erp-account-prices.md`). "Fill the lines" replaces the editor's lines, nothing else.
- Architect (2026-12-05, #13176): "Fill the lines" and a copied quote do not apply an account's terms; a fill that did would depend on whether the account was chosen first and would silently override a price kept on purpose.
- Owner (2026-12-19, `workflow/decisions-made-product-255.md`): on a changed account a price the system wrote at a pick follows the new account (PR #16593, `erp-price-account-change.md`). A line filled from a template carries no pick mark, so its price and discount stay; the note under the lines counts it when they differ from the new account's terms. Picking a product on such a line afterwards applies the terms as usual.

Related: docs/memory/erp/erp-quote-templates.md, docs/memory/erp/erp-account-prices.md, docs/memory/erp/erp-price-account-change.md
