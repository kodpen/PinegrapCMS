---
name: prices-with-tax-switch
description: "Prices include tax" (plan shop-prices-with-tax), the switch: where a shop turns it on, the question before it, who may, open carts and checkout pages, which new sites start with it on
module: prices_with_tax_setting
---

## Where does a shop turn "Prices include tax" on?
- Site Settings › Ecommerce, the Store row, under Tax (`pg_prices_with_tax_row()`). Off on every site that updates: no migration step and not the baseline holds the row, a test looks.
- Who: whoever opens the Tax switch beside it, a manager and above; a role 3 account and a visitor signed out write nothing through `settings_pane.php` (confirmed 1, 2026-12-25). No route of the API or MCP tool turns it; an assistant's proposal never may (`plans/assistant-reach-settings.md`).

## What is asked before it is turned?
- On the flip, once: that no price is rewritten, that a supplier feed's prices alone can change from its next pull on (named only while Tax is on and a feed that is on or paused has a margin, `pg_prices_with_tax_feeds_read()`), one product of the shop with what a buyer pays then and until now, that placed orders and subscriptions keep their rule and open carts follow. A no puts the switch back; the way back to the stored state asks nothing (`data-pg-commerce-asks`).
- The product is the first on sale whose price holds a tax at the shop's own rate; a shop with none reads "100". The marketplaces are named only where an account sends prices.

## What does a save write?
- Only a switch turned on that very screen (`ecommerce_prices_include_tax_was`, `pg_prices_with_tax_turned()`): a pane opened before somebody else turned it, saved for another reason, leaves it. Its own line goes to the Site Log. The save makes the stored pages old, as every settings save does (confirmed 1, 2026-12-25).

## What does a buyer with an open cart or checkout page see?
- The cart follows at its next pass and says once that the total changed (`prices-with-tax-cart.md`).
- An order sent from a checkout page drawn before the turn is held once with that sentence and the new total (`submit_order.php`). Before, turning it on placed the order at 129.00 from a page that said 154.80: the check of the total lets a lower one pass.
- An order at a payment service completes as it was sent.

## Which new sites start with it on?
- Every country but the United States and Canada: `pg_install_prices_include_tax()` (install_region.php), one list; the row is written with the region, on the screen and with `PG_INSTALL_DESIGN=later`.
- The classic sample site has no country of its own: it is a United States shop and starts with it off.

## What does it cost?
- The Ecommerce pane: 247 queries where it was 238, 3 KB more; none grows with the products (20 are read).

## Tests?
- `tests/prices_with_tax_setting_test.php`. Walked on a sandbox 2026-12-25 with a product of 129.00 at 20 %, both ways: product, cart, checkout, receipt, View Order, return, ERP invoice, Order Report, counter sale over the API, two renewals.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/prices-with-tax-cart.md, docs/memory/platform/install-region-built.md
