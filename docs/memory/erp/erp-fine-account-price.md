---
name: erp-fine-account-price
description: An account's own price finer than a hundredth (0.085 a word): how the Account prices screen reads, stores and writes it, which readers get the exact price, what the shop does with it
---

## Where is an account's price of 0.085 kept and read?
- In `erp_account_prices.price` (hundredths) and `price_fine` (millionths or 0), always written together; `erp_price_exact($row, 'price')` reads them. A SELECT takes the column through `erp_account_price_fine_select()`, which leaves it out on a site whose update has not run.
- Whether an account has an own price is asked of `erp_account_terms_own_price()`, never of `price > 0`: 0.004 has 0 hundredths.

## What does the Account prices screen take?
- Up to four decimals; a fifth is refused with a sentence, never rounded ("Account price: 0.08501 has more than 4 decimals."). A currency without decimals refuses any fraction. Without the column a finer price is refused with a sentence that names the update.
- The cell is a price box (`erp-price-box.md`): left at 1.085 where a comma is the decimal mark, it is saved as 1,085.00, written out as 1.085,00 and says so under the box; the line stays after the save until another figure is typed. It opens with `erp_account_price_input()`, the same writing, so a price left as it was is not saved again.

## What does the shop charge for a price of 0.085?
- The nearest hundredth: 0.085 is 0.09, 0.0849 is 0.08. `erp_storefront_own_price()` (`includes/erp/storefront.php`) is the one place that says so. Owner (2026-12-26): the shop rounds an account's finer price to the nearest hundredth, as a shop price is whole hundredths; the ERP line keeps the exact price.
- Never below 0.01: 0.004 is 0.01 in the shop, not "no price" and not free.
- The screen says it under the Net price: "In the shop: $0.09", or "At the counter: $0.09" while account prices are off in the shop, as a sale made by staff charges them all the same. No line where the two are one figure.
- Everything that asks `erp_storefront_price()` gets hundredths by this rule: cart, catalogue, counter sale, market cart, subscriptions, `POST /orders`.

## Which reader gets the exact price?
- A new line of a Sales invoice or a Quote: `get_erp_products.php` gives `account_terms.price_exact` ("0.085") only for a finer price, and the picker writes it into the unit price box, also when the account changes.
- `erp_storefront_line_figures()` gives `unit_price_fine` for the draft invoice of a delivery note.
- The API's account prices give and take `price` (9) and `price_exact` ("0.085") by the rule of a line: `erp-api-fine-unit-price.md`.

## What does the Excel file hold?
- A finer price is a number with all its decimals, an ordinary one stays money. No screen reads a file of account prices or of document lines; the test reads the file's values back to the same prices.

## What does a move to another base currency do?
- It converts both columns as one price: `commerce/base-currency-move-catalogue.md`.

Tests: `tests/erp_fine_account_price_test.php`, `tests/base_move_catalogue_test.php`.

Related: docs/memory/erp/erp-fine-unit-price-model.md, docs/memory/erp/erp-account-prices.md
