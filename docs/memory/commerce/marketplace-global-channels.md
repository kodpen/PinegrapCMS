---
name: marketplace-global-channels
description: Global sales channels (eBay, Etsy, Amazon, TikTok Shop): shared rules, how marketplace tables fit several countries and currencies, where a new marketplace is named
---

## What was built, and where is each?
- The owner asked for global sales channels on 2026-11-27 (poll 246, `workflow/decisions-made-product-117.md`). Built in this order, none with a table or a column: eBay (`marketplace-ebay.md`), Etsy (`marketplace-etsy.md`), Amazon (`marketplace-amazon.md`), TikTok Shop (`marketplace-tiktok.md`, the last, PR #12912).

## Which rules do the four share?
- Architect (2026-11-27): each site registers its own application at the marketplace and connects it in the connected accounts layer (`workflow/decisions-made-panel-14.md`). Tokens never sit in a marketplace table: the account names its connection in its sealed JSON, as Merchant Center does.
- Architect (2026-11-27): one marketplace account a country or shop, its country or shop in the sealed credentials; a price abroad is the base price converted to the account's currency when sent (`ebay-stock-price.md`).
- Orders only by the scheduled pull, no webhook subscribed; money in integer minor units. A marketplace's keep limit for buyers' data is a Privacy centre rule, off by default (`amazon-privacy-rule.md`).
- Each was built from the marketplace's own pages with recorded answers as fixtures; nothing was tried live, the first try is the owner's.

## How do the tables fit several countries and currencies?
- `marketplace_product_map` holds one row an account and product: one remote code, one status, one error. The same product sold in several countries therefore takes one account a country, and is paired once a country.
- The category cache is keyed by provider; a tree that changes by country is cached under the connector's `category_key` (`amazon:<marketplace id>`, `tiktok:<region>`, `ebay-categories.md`). Etsy's one tree needs none.
- Orders keep the package's currency in `orders.currency_code` (`marketplace-order-money.md`). `mp_product_row()` gives the base currency only, so each connector converts. `marketplace_price_state` has no currency (`marketplace_price_log` has): the repricer abroad is a question first.
- A Markets price list a country (`markets-overview.md`) is not sent to a marketplace.

## Where is a new marketplace named?
- Its connector and `mp_providers()` row (`marketplace-outbound-layer.md`); its connect provider `includes/connect/providers/<key>.php`; `pg_connections_registry()` in `includes/fn/connections_registry.php`; the Marketplace settings' search words in `includes/settings/registry.php`; a relay e-mail domain in `mp_order_email_is_personal()`. No add-on can register a connector.
- What the base gained with each: "What did the base gain?" in each marketplace's file.

## What is still the owner's?
- Kodpen registering one application and running a broker (model B), put off on 2026-11-21.
- A Markets price list sent to a marketplace in place of the converted price; a picture's remote id stored (Etsy and TikTok upload pictures again).
