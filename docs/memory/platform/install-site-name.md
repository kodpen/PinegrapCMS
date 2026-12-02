---
name: install-site-name
description: The installer's "Site name" field on the Administrator step (2026-11-28): its check, the two config values it writes, when it is not asked
module: install_first_day
---

## What does the "Site name" field do?
- It is the first field of the installer's Administrator step (`install/index.php`), required in the form, with the help "Shown in the browser's title, in e-mails and in search results. It can be changed later."
- After the starter site is loaded, the name is written to `config.title` and `config.organization_name` (step "Named the site"), in both starters. Before, a new site was called "liveSite" ("Web Sitem" in Turkish) and "Our Organization".
- Decided: `workflow/decisions-made-product-122.md`, poll 260.

## Where are its rules?
- `includes/fn/install_first_day.php`, loaded by the installer only: `pg_install_site_name_clean()` (control characters and runs of white space become one space, trimmed), `pg_install_site_name_refusal($value, $posted)` and `pg_install_site_name_values()` (column => value, empty for no name). Test: `tests/install_first_day_test.php`.
- At most 100 characters (`pg_install_site_name_max_length()`): `organization_name` is varchar(100).

## When is it not asked or not written?
- A restored backup keeps its own names: the field is hidden unless "A new site" is chosen on the Language step, and the server checks and writes it only for a starter.
- A request without the field (the command-line installation, `includes/install_cli.php`, has no variable for it) is not refused and keeps the starter's names.

Related: docs/memory/ui/first-day-drawing.md, docs/memory/platform/install-design-step.md
