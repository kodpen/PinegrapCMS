---
name: privacy-rules-shown
description: Which retention rules have a row on Privacy centre › Retention rules: the catalogue's needs key (a marketplace provider or a table), pg_privacy_rule_shown(), pg_privacy_rules_present() (PC1)
module: privacy_retention
---

## Which rules have a row?
- A catalogue entry with `needs` is bound: `amazon_orders` `array('marketplace' => 'amazon')`, `tiktok_shop_orders` `array('marketplace' => 'tiktok_shop')`, `volunteers` `array('table' => 'volunteers')`. A new bound rule brings its own `needs`.
- `pg_privacy_rule_shown($key, $rule, $present)` (pure, `privacy_retention.php`): an unbound rule always; a bound one while it is on or while `pg_privacy_rules_present()` says the site holds what it works on: an account of the provider in `marketplace_accounts` (the rule reaches only orders mapped to such an account, so an account covers "an order mapped to one"), or a row in the table.
- The card filters only when given `present`. The engine, the save (a missing field keeps the stored period; the switch is off anyway) and the inventory's retention words are unchanged: a rule not shown is off.
- Posts `action=rules_save` with `rules[<key>][on|period]`, `rules[forms][pages][<page id>]`, `interval` to `pg_privacy_rules_save()`; an invalid field is one error naming the rule. A save that changes a rule drops its yes (the save function's rule).

## Why?
- Plan privacy-centre-first-use, PC1 (2026-12-02): every rule had a row whatever the site used, so "Amazon orders" and its line showed on a site with no Amazon account. The condition lives in the catalogue entry, so a new marketplace rule brings its own.

## Tests?
- `tests/privacy_centre_test.php` (`test_privacy_rule_shown_follows_the_catalogue_needs`, `test_privacy_centre_rules_card_hides_rules_the_site_cannot_use`); `tests/privacy_retention_test.php` pins the two marketplace entries with their `needs`.

Related: docs/memory/core/privacy-rules-card.md, docs/memory/commerce/amazon-privacy-rule.md, docs/memory/commerce/tiktok-shop-privacy-rule.md
