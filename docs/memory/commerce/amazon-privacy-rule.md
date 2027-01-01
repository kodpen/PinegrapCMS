---
name: amazon-privacy-rule
description: Privacy centre rule "Amazon orders" (amazon_orders, off, 30 days at most): the day each order counts from, only its own return, refund or goods to send hold it, the dry run's bases, Amazon's clause
module: privacy_retention
---

## What does Amazon's policy say?
- Data Protection Policy 2.1 (read again 2026-12-01, sellercentral.amazon.com/mws/static/policy?documentType=DPP): PII kept no longer than 30 days after order delivery, and only to fulfil the order, remit taxes, produce invoices and legal documents, or meet the law. Nothing on cancelled orders.

## What is the rule?
- `amazon_orders` in `pg_privacy_rules_catalogue()` (`includes/fn/privacy_retention.php`): days, default 30, 1 to 30 (more than Amazon allows is refused), table `orders`, entries `ship_tos`, `order_returns`, `shipment_labels`, `orders` (anonymised, rows kept). Off by default, dry run and yes first, as every rule (`core/privacy-retention-rules.md`). No table, no column.
- Picks finished orders (complete, exported, cancelled) linked to an `amazon` account through `marketplace_order_map`, still holding buyer data (the orders field set's pending condition), whose day is before the period (`pg_privacy_rule_amazon_sql()`).
- `pg_privacy_rule_amazon_sql()` and `pg_privacy_rule_amazon_bases()` take the provider (default `amazon`); TikTok Shop's rule reuses them (`commerce/tiktok-shop-privacy-rule.md`).

## Which day does an order count from?
- Architect (2026-12-01): a cancelled order from `orders.cancelled_at`; any other from the recorded delivery (last parcel `delivered_at`, else a `ship_tos.delivery_date` not after today), else the ship day (latest parcel `shipped_at`, else a `ship_tos.ship_date` not after today). Why: the import records no delivery for Amazon (`mp_amazon_order_stage()` has no delivered stage, `amazon-orders.md`), so without the ship day most orders would never be reached; AZ6's pull stays as it is.
- An order with no day at all (a cancelled one without `cancelled_at` too) is not taken.
- The dry run adds `bases` (`pg_privacy_rule_amazon_bases()`): due orders counted from delivery, from shipping, from cancellation, and "No day record: N not taken", shown as effect lines on the Retention rules card.

## What holds an Amazon order back?
- Goods still to be sent (`privacy-rule-marketplace-parts.md`).
- Architect (2026-12-01): beside that only its own open return (`pg_return_open_statuses()`) or a refund not settled on it (skip `refund`, `pg_privacy_rule_refund_open_statuses()`). The buyer's other orders, a balance, a booking and the 60-day open order window do not hold it.
- Why it keeps `core/privacy-centre-decisions.md`: the rule anonymises only the order's fields (scope `order_ids` and its `return_ids`), never the person, the contact or a user account; a delivered Amazon order owes the shop nothing, as Amazon took the payment; invoices and ERP records stay out of reach. An order of a user with a panel role is anonymised too; the user stays.
- The card says it under the line of what no rule removes.

## Where is it named?
- The Amazon provider's setup lines (Connections › Amazon) end with the rule's place: Contacts › Privacy centre › Retention rules › Amazon orders.
- Inventory retention `amazon_orders` ("Rule: Amazon orders") on `orders` and `ship_tos`. The Site Settings overview does not list it (nor volunteers).

## Tests?
- `tests/privacy_retention_test.php` (`test_privacy_rule_amazon_orders`), `tests/privacy_centre_test.php` (bases effects, sample link), `tests/amazon_test.php` (setup line). Built in AZ7 (`marketplace-amazon.md`).
