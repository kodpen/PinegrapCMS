---
name: sales-channels-global-tt5b
description: Step TT5b of sales-channels-global (architect 2026-12-02): the Privacy centre rule "TikTok Shop orders", built as Amazon's; a revoked authorization starts nothing; TikTok's clause
---

## What does TikTok's policy say?
- TSP Security and Data Protection Policy (effective 20 December 2026, read 2026-12-02 for TT5, #12852). 18.1: buyers' personal data in orders is kept no longer than 30 days after order delivery, and only to fulfil orders, remit taxes, produce invoices and meet the law. 18.2: it is deleted within 30 days after the seller's authorization ends.

## What was settled? (architect 2026-12-02, agent channel request 320; not the owner's words)
- The 30 days are a Privacy centre rule, off by default, as Amazon's (`commerce/amazon-privacy-rule.md`). TT5 lands without it, as Amazon's orders did before AZ7.
- A revoked authorization starts nothing: every rule is opt-in and removes only after a person's yes (`core/privacy-centre-decisions.md`). It stays the shop's job, said where it is read.

## TT5b (S): what is built?
- `tiktok_shop_orders` in `pg_privacy_rules_catalogue()` (`includes/fn/privacy_retention.php`): days, default 30, 1 to 30 (more is refused), table `orders`, entries `ship_tos`, `order_returns`, `shipment_labels`, `orders` (anonymised, rows kept). Off by default, dry run and yes first. No table, no column.
- It picks finished orders linked to a `tiktok_shop` account through `marketplace_order_map` that still hold buyer data and whose day is before the period.
- The day: a cancelled order from `orders.cancelled_at`; any other from the recorded delivery, else the ship day, as Amazon's rule reads them. TT5's import records a delivered stage, so most orders count from delivery. An order with no day is not taken.
- Held back only by its own open return or a refund not settled on it.
- `pg_privacy_rule_amazon_sql()` and `pg_privacy_rule_amazon_bases()` take the provider instead of being copied; `amazon_orders` and its tests stay as they are.
- The dry run's bases lines and the inventory's retention line ("Rule: TikTok Shop orders" on `orders` and `ship_tos`), as Amazon's.
- The TikTok Shop provider's setup lines end with the rule's place and one sentence: TikTok asks that buyers' data be deleted within 30 days after the authorization ends, and the rule with a short period removes the orders that have a day. The rule's help line says the same.
- Its row shows as PC1 of `privacy-centre-first-use` says (the rule on, a `tiktok_shop` account, or an order mapped to one); whichever of the two steps starts second brings the condition.
- Tests beside Amazon's in `tests/privacy_retention_test.php` and `tests/privacy_centre_test.php`. Opened on a sandbox: the Retention rules card with the new rule and its dry run.
- Memory: `commerce/tiktok-shop-privacy-rule.md`. TT6 deletes this file with the plan.

Related: docs/memory/commerce/amazon-privacy-rule.md, docs/memory/core/privacy-centre-decisions.md, docs/memory/plans/sales-channels-global-steps.md
