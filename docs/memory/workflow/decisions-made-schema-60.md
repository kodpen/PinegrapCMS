---
name: decisions-made-schema-60
description: Decisions made, schema part 60 (2026-12-01): a site-wide choice of units (kilograms and centimetres, or pounds and inches) kept in one new config column
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-59.md`.

## Does the site get a choice of units? (owner, 2026-12-01, agent channel poll 14, message 255)
- Before: a product's weight and size boxes opened in pounds and inches every time; typing kilograms and centimetres needed the "Convert to metric system" switch for each product, and the choice was not remembered. No setting held the site's units.
- How it came up: the architect's tour of dev.pinegrap.com on 2026-12-01, on a Turkish site.
- The question, with its cost said: a site-wide choice of units, the figures still stored in pounds and inches, one new column in `config`. The other ways offered: the switch remembering its last position in the browser, without a schema change; after the launch; as it is.
- Owner: "Evet, site ayarı olsun".
- Decided: Site Settings › E-Commerce gets "Units" (kilograms and centimetres, or pounds and inches). The panel's boxes for a weight or a size show and take the chosen units; the columns keep pounds and inches.
- The schema part: one column, `config.ecommerce_metric_units` (`tinyint(1) unsigned NOT NULL DEFAULT 0`), added by a migration step of the open version with the idempotent helper. A new site is installed with 1, in the United States and Liberia with 0 (`commerce/new-site-units.md`).
- Running sites: the column's default keeps pounds and inches until the administrator changes it; stored figures, the API, import and export, the carriers' requests and the site's templates do not change.
- Plan: `site-units-setting`, steps UN1 and UN2.

Related: docs/memory/workflow/decisions-made-schema-59.md, docs/memory/commerce/product-screen-units-and-commission.md
