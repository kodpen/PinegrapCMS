---
name: erp-account-prices-api
description: An ERP account's own prices over the Site API and MCP (#19871): discount_rate on the account, its price rows read in pages, set and removed up to 500 a call, all or none
---

## How is an account's discount on everything else read and written?
- `discount_rate` (a percentage, 0 for none) is on the account answer, and `POST /erp/accounts` and `POST /erp/accounts/{id}` take it. Both read it with the Account prices screen's `erp_account_discount_rate_parse()` and write it with `erp_account_discount_save()`, after the card.
- It is taken on a supplier-only account and on one that uses another's prices too, as the screen takes it: kept, and not used there.

## Which routes hold the price rows?
- `GET /erp/accounts/{id}/prices` (`erp:read`): product, list price, account price, discount and the net price the screen shows, in pages walked by product id.
- `POST /erp/accounts/{id}/prices` and `POST /erp/accounts/{id}/prices/remove` (`erp:write`, `dry_run`): up to 500 rows a call, all or none. Handlers: `includes/erp/api_account_prices.php`; reading and writing: `includes/erp/price_lists.php`.

- An item is the product's whole terms: a price or a discount left out is cleared, a product not named stays as it is. `erp_account_prices_save()` reads every item first, then writes in one transaction; unchanged rows are skipped and not counted in `changed`. Remove names products that had no row in `not_listed`, so a repeated call is safe.
- Cost does not grow with the list: 26 queries a page and 35 for a call of 500 rows, measured on an account with 3,000 rows.

## What is refused?
- A supplier-only account and an account that uses another account's prices: 422, nothing is written. The screen only warns there, since a person sees the warning; a program would go on filling a list nobody buys at.
- A product that is gone or in the Recycle Bin, a product named twice, a row with neither a price nor a discount.

## Which currency is a price in?
- The store's main currency, in minor units and in the catalogue's basis, whatever currency the account is kept in; the answer names it in `currency`. A yen shop's prices are in hundredths as everywhere in the API.

Related: docs/memory/erp/erp-account-prices.md, docs/memory/erp/erp-shared-prices-api.md
