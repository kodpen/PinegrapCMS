---
name: first-day
description: A new site's first day as built (FD1, FD2): the installer's "Site name", the last screen's signing-in "Set up your site", the created administrator on the new dashboard
module: install_first_day
---

## What does a new site's owner meet now?
- The installer (`install/index.php`) has five steps: Language, Database, Administrator, Design, Summary (`platform/install-five-steps.md`). The Administrator step's first field is "Site name", written to `config.title` and `config.organization_name` after the starter loads (`platform/install-site-name.md`).
- The last screen: the head and the figures, then the filled "Set up your site" and the quiet "View site", then the mail note. "Set up your site" signs the created administrator in and opens `welcome.php` (`ui/first-day-sign-in.md`).
- The created administrator has `user_home` 0 and the new dashboard on, so the first panel screen is the dashboard with the dialog "What is this site for?" and the "Set up your site" card (`launch-journey.md`). Nothing of the dashboard was drawn anew.
- Decided: `workflow/decisions-made-product-122.md` (polls 260 to 262). The sheet and the state before: `ui/first-day-drawing.md`.

## Where is the code?
- `includes/fn/install_first_day.php`: the site name's clean, refusal and values; the sign-in grant, its key check and its hour. Test: `tests/install_first_day_test.php`.
- `includes/install_first_sign_in.php`: the button's POST, handed over from `install/?install_action=first_sign_in` before the installer runs.
- `install/index.php`: the field, its server check (starter only), "Named the site", `pg_dashboard_v2_set_enabled($user_id, true)` and `$output_install_buttons`, printed in both copies of the last screen.

## What does it never touch?
- A restored backup: no "Site name" (field hidden, not checked or written). When the backup already had the administrator, nothing signs in and the filled button is "Control Panel".
- An upgrade: its last screen (`pg_upgrade_success_html`), nobody's name, home page or dashboard.
- Anyone but the administrator the installer created, and only the installing browser, once, within an hour. The command-line installation makes no grant and keeps the starter's names.
- No table, column or seventh step; maintenance mode stays off (poll 263), but for the design chosen later (`platform/install-design-later.md`). The dashboard's switch stays each person's own (`workflow/decisions-made-product-17.md`).

## What came after?
- DW4 (#12380) in the same file: on a new installation every person starts on the new dashboard (`dashboard-v2-new-site-default.md`) and an "Order Shipped" e-mail is switched on (`commerce/new-site-shipping-mail.md`).

Related: docs/memory/ui/first-day-sign-in.md, docs/memory/platform/install-site-name.md, docs/memory/ui/first-day-drawing.md, docs/memory/ui/launch-journey.md
