---
name: erp-price-account-change
description: The ERP line editor reprices the lines a pick priced when the account of a Sales invoice or Quote changes: the per-line mark, what stays, the note's two counts
---

## What happens to the lines when the account changes?
- Sales invoice and Quote only (`assets/js/erp_invoice_editor.js`, `repriceForAccount()`); a purchase: nothing, terms are sales only.
- Every line with a product is read again for the new account: `get_erp_products.php?ids=3,5&account_id=…` (`erp_product_ids_in()`, `erp_products_for_lines()`, `includes/erp/products.php`), at most 200 ids, binned products left out.
- Only the price part of a pick is applied (`applyPricing()`): unit price, campaign, the terms' discount and the hint. Name, description and quantity stay; VAT follows on its own path (`refreshZoneRates()`).
- The price part (unit price and campaign) and the discount part are judged apart: a line whose price is the system's but whose discount was typed gets only the price, and the other way round.
- Owner (2026-12-19): the price and discount the system wrote at the pick follow a changed account; a price typed by hand, or one from a template or a copy, stays; a note counts the lines.

## How does a line know its price is the system's?
- A pick stores what it wrote in `data-erp-pick-price` and `data-erp-pick-discount`; a part is the system's while its box still holds that text. No schema.
- An empty discount box at the pick counts as the system's; a discount typed before the pick and left standing does not.
- The `data-erp-terms-discount` a saved line is drawn with (#16551, to clear an old discount on the next pick) is not this mark: lines from a saved document, a copy or a template are never rewritten.

## What about a document in another currency?
- The price box stays empty, as at a pick, and the hint names the new account's price; the discount part still follows.

## What does the note under the lines say?
- `data-erp-reprice-note`, counted by `repricePlan()` (pure, run under Node in `tests/erp_account_reprice_test.php`).
- "Lines repriced for the new account: N." counts lines whose figures changed; a system part already equal to the new terms is rewritten but not counted.
- "Lines that keep a price or discount other than the new account's terms: N." counts, among the other lines with a product, those whose price (not compared in another currency), campaign or discount differs from what the new terms write.
- Both zero: no note. It is cleared at the next change of account.

Related: docs/memory/erp/erp-account-prices.md, docs/memory/erp/erp-quote-template-fill.md
