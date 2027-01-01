---
name: tiktok-shop-privacy-rule
description: Privacy centre rule "TikTok Shop orders" (tiktok_shop_orders, off, 30 days at most) built on Amazon's; a revoked authorization starts nothing
module: privacy_retention
---

## What does TikTok's policy say?
- TSP Security and Data Protection Policy (effective 20 December 2026, read 2026-12-02). 18.1: buyers' order data kept no longer than 30 days after delivery. 18.2: deleted within 30 days after the seller's authorization ends.

## What is the rule?
- `tiktok_shop_orders` in `pg_privacy_rules_catalogue()`: the same spec as `amazon_orders` (days, default 30, 1 to 30, table `orders`, entries `ship_tos`, `order_returns`, `shipment_labels`, `orders`). Off by default, dry run and yes first. No table, no column.
- It reads finished orders mapped to a `tiktok_shop` account through `marketplace_order_map`; the day, the bases and the holds are Amazon's (`commerce/amazon-privacy-rule.md`). TT5's import records a delivered stage, so most orders count from delivery.

## How is Amazon's code shared?
- `pg_privacy_rule_marketplaces()` maps rule key to provider (`amazon_orders` => `amazon`, `tiktok_shop_orders` => `tiktok_shop`). `pg_privacy_rule_candidate_where()` reads it; `has` carries the facts under the provider's key.
- `pg_privacy_rule_amazon_sql($now, $has, $provider = 'amazon')` and `pg_privacy_rule_amazon_bases($rule, $now, $provider = 'amazon')` take the provider; Amazon's calls and tests are unchanged.
- `pg_privacy_rule_one()` sends `tiktok_shop_orders` to the `amazon_orders` branch: only its own open return, unsettled refund or goods to send hold it, only the order and its returns are anonymised.

## What happens when the authorization ends?
- Architect (2026-12-02): nothing starts; every rule is opt-in and removes only after a person's yes (`core/privacy-centre-decisions.md`). It stays the shop's job.
- Said in two places: the TikTok Shop provider's last two setup lines (switch on the rule TikTok Shop orders in Contacts › Privacy centre › Retention rules, then TikTok's 30 days after the authorization ends) and a help line under the Retention rules card.

## Where else is it named?
- Inventory retention `tiktok_shop_orders` ("Rule: TikTok Shop orders") on `orders` and `ship_tos`. Sample rows open `view_order.php`. Not in the Site Settings overview.

## Tests?
- `tests/privacy_retention_test.php` (`test_privacy_rule_tiktok_shop_orders`), `tests/privacy_centre_test.php` (sample link), `tests/tiktok_shop_test.php` (setup lines). Built in TT5b (`marketplace-tiktok.md`).
