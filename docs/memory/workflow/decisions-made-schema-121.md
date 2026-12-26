---
name: decisions-made-schema-121
description: Decisions made, schema part 121 (2026-12-25 and 26, architect): the last shape of key_codes.notes and config.product_image_code_template, the column ws_agents.hourly_max
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-120.md`.
- All of this part is the architect's, settled on a coordinator's question or after an owner decision named in it; none is an owner decision.

## What is the last shape of key_codes.notes and config.product_image_code_template?
- Found by the walk of what cannot be undone: a site that came by the upgrade path held another shape than a new installation (`migrations/legacy.php` adds `key_codes.notes` as MEDIUMTEXT with a default, an old step adds `product_image_code_template` as a nullable TEXT).
- Target, as `includes/install/baseline.sql`: `key_codes.notes` LONGTEXT NOT NULL; `config.product_image_code_template` TEXT NOT NULL, no default.
- Measured (confirmed 1, 2026-12-25): only these two columns differ, and only from the Turkish starter; after the step no difference is left on MySQL 5.7, 8.0, 8.4 and MariaDB 10.3, 10.11, 11.4; 0.4 s for 100,000 key codes.
- `tools/check_install.sh` compares both starters and `baseline.sql` in CI. The change rides the catch-up step of #20834.
- Not tried: a site older than the 2021.3 starters.

## Where is an agent's hourly wake limit kept?
- `ws_agents.hourly_max` SMALLINT UNSIGNED NOT NULL DEFAULT 30: in the table's CREATE and by `install_add_column()` where the table stands, one step of the open version, run twice.
- Why a column: the limit is each agent's (`decisions-made-product-385.md`). Every reader of the brake asks one function for the agent's limit; the constant `WS_AGENT_HOURLY_MAX` stays as the default.

Related: docs/memory/workflow/decisions-made-product-385.md, docs/memory/workspace/agent-wake-waits.md
