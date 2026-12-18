---
name: settings-ecommerce-hunt
description: Bug hunt of Site Settings › Ecommerce folded rows (2026-12-18): Address autocomplete and Product feeds rows now say a broken state; what read clean, what was left
module: commerce_settings_fold
---

## What was read?
- `includes/settings/commerce.php`, `includes/fn/commerce_settings_fold.php`, `includes/settings/fold.php`, the facts they take from `prep.php`, `address_autocomplete.php`, `product_feeds.php`, `stock_moves.php`, `carrier_api.php`, `carrier_labels.php`; tests `settings_commerce_fold_test.php`, `settings_commerce_rows_hunt_test.php`. Earlier hunts: #12443 (referral figure), #13889 (unconnected payment methods).

## What was fixed?
- Address autocomplete switched on whose provider's key was removed on Connections: the card warned "gives no suggestions", the closed row said "Off" with no attention. Now "Connect {name} in Connections", amber "Not connected", attention; `pg_commerce_fold_address($store_on, $provider, $unconnected)`, the provider being `pg_addr_settings_provider()`.
- A feed switched on whose last build failed (no seller name, no product page…): the card said it in red, the row showed the old file's "Built today …" with pill On. Now "{feed}: the last build failed", amber "Failed", attention; `pg_commerce_fold_feeds(…, $failed)`. With the store off the store's line still wins.
- Tests: `tests/settings_commerce_rows_hunt_test.php`.

## What read clean?
- Store off: every pill Off, no attention, every line the part's own state; `pg_settings_fold_pick()` opens the first attention row, else Store.
- Store's tax-exempt part, Shipping's one/several recipients and carriers, Stock locations' counts (the default location cannot be turned off, so "1 locations, 1 off" never shows), Gift cards, Rewards, Reference price, Affiliate rate, Referral reward, the feeds' day and clock.
- Escaping of row lines, pills and names (`h()` in `pg_settings_fold_row()`), the pane's field values; the pane's strings all translated (`check_lang.php`).

## What was left, and why?
- Shipping does not ask for a UPS or FedEx switched on whose API keys are gone: `pg_carrier_api_connected()` only drops it from the line. Whether the row should ask is the same rule as payments, but the carrier switch and its keys live on two screens; left for a later hunt.
- Cards on with no payment gateway lists "Cards" as working: an old store may take card numbers for manual charging, so it is no fault without a decision.
- Referral programme on before its upgrade step shows pill On; the card says it gives no reward yet.

Related: docs/memory/ui/settings-ecommerce.md, docs/memory/ui/settings-ecommerce-row-lines.md
