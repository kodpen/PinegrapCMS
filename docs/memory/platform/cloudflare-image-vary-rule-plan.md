---
name: cloudflare-image-vary-rule-plan
description: How Cloudflare Tools writes the WebP Cache Rule: create, add, update, none or failed from the entrypoint read; a rule added by hand and one set to Bypass cache
module: cloudflare_tools
---

## How does Write the cache rule decide what to do?
- `pg_cloudflare_image_vary_plan()` reads the entrypoint GET: 404 → `create` (PUT the entrypoint with the rule), our ref missing → `add` (POST `rulesets/<id>/rules`, appended last, so it wins over earlier rules), ref found but not current (`pg_cloudflare_image_vary_rule_current()`: expression, action, enabled, `cache` true, Accept normalize with image/webp) → `update` (PATCH the rule), current → `none`, read failed → `failed`. Ids are taken only as 32 hex.
- A rule with another ref that is current (made with the card's "Add the rule by hand" steps; the dashboard sets its own ref) also gives `none` (#13452): before, the card said "Not written" and the button added the same rule twice. A rule switched to Bypass cache (`cache` false) is not current (#13452): before, it showed "In place" with no copy kept.
- A failed read or write shows Cloudflare's reason; the card's "Add the rule by hand" steps open by themselves when the read failed (token without Zone › Cache Rules › Edit).

Pinned by `tests/cloudflare_image_vary_test.php`.

Related: docs/memory/platform/cloudflare-image-vary-rule.md
