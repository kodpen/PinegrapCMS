---
name: market-currency-change
description: A market's currency change refused while products carry a fixed price in it (PR #12396, bug #12365): the check, the drawer's error, the two ways out, nothing converted or dropped
module: markets, market_prices
---

## What is refused?
- Saving a market (Markets screen, its drawer) with a different currency while `market_prices` holds a row of that market. Nothing is written: name, countries and the rest stay as saved.
- A market without fixed prices changes its currency as before; a new market is never refused by this check.
- Recycle Bin products count: their rows are kept and charged again after a restore.

## Why?
- Architect (2026-11-29): a figure a person typed is never turned into another figure by the software. `market_prices.price` is minor units of the currency it was typed in; after a currency change the cart charged that number in the new currency (#12365). So no conversion, no silent drop, no schema change. Waiting for the owner's morning look.

## What does the error say?
- One line in the drawer: the count of products with a fixed price, the currency they were typed in, and the two ways out: clear those prices (Edit Product, "Prices by market", or the import's `price:<market name>` column with 0), or add a market in the new currency and move the countries to it.
- The market name in the import column is the saved name, the one the import matches.

## Where is it in code?
- `pg_market_currency_change_error($stored, $asked, $fixed_count, $name)` (`includes/fn/markets.php`), pure: '' when the code stays (case aside), the market is new or the count is 0.
- `pg_market_prices_count_market()` (`includes/fn/market_prices.php`) counts the rows; `pg_market_save()` asks both before the country check and the write.
- Tests: `tests/markets_test.php` (`test_markets_currency_change_error`, `test_markets_save_checks_currency_change`).
