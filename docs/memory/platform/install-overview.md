---
name: install-overview
description: Start file of the installer's memory (install/index.php): five steps, the baseline a new site starts from, Design step, design later, run, owed last steps, command line, decisions
module: install_first_day
---

## What is the installer?
- `install/index.php` installs a new site or restores a backup in five steps, Language, Database, Administrator, Design, Summary, drawn in the panel's look by `includes/install/*.php` (`install-five-steps.md`, `install-screen-frame.md`).
- The owner's decisions on it: `workflow/decisions-made-product-151.md` (five steps, the design choice in the installer and the New design window, the classic sample site as a small choice, closed until the first design), `decisions-made-product-122.md` (site name, first sign-in), `decisions-made-product-35.md` (the Design step's look).
- A new site with a template or "later" starts from one language-free baseline, words and region in the chosen language; the classic sample site is `english_default` in English (`install-baseline-why.md`, owner 2026-12-11).

## Which file holds what?
- The five steps, a backup skipping Design: `install-five-steps.md`.
- Baseline: why `install-baseline-why.md`; loading `install-baseline-path.md`; file and builder `install-baseline-build.md`; words `install-seed-words.md`; region `install-region-files.md`, `install-region-shipping.md`; "Sample pictures" `install-sample-pictures.md`; `turkish_default` on the command line `install-starter-turkish-old-name.md`.
- Frame, Language, Database, Administrator and Summary steps: `install-screen-frame.md`; the Site name field: `install-site-name.md`.
- The Design step (chips, search, tiles, "later", the sample site link): `install-design-step.md`; how a template is written in a second request: `design-template-install-at-setup.md`; what it takes of the starter: `install-starter-leftovers.md`, measured in `new-site-census-leftovers.md`.
- Design later (closed with a "being set up" page until the first design): `install-design-later.md`.
- Run, result, restore way: `install-run-screen.md`; a run cut and continued: `install-owed-steps.md`, `install-cut-before-ready.md`, `install-design-request-cut.md`.
- PHP too old, extension missing: `install-server-needs.md`.
- Lock, existing site, upgrade, roll-back, demo notice: `install-other-states.md`, `install-existing-site-warning.md`, `update-rollback-installer.md`.
- The last steps owed after the site is in place: `install-owed-steps.md`, `install-owed-panel.md`, `install-owed-design-day.md`.
- Without the screen: `install-command-line.md`.
- Where a new site's sign-in, account, cart, search and e-mail pages come from per start: `new-site-census-starts.md`; the deletion refusals: `new-site-census-deletes.md`; pages a New design window start lacks: `designer/new-design-feature-pages.md`.

## What must a change never do?
- Touch a running site, a restored backup or a command line installation without `PG_INSTALL_DESIGN` through a new-installation feature: design later, the purpose and the leftovers' removal are for new installations on the new path only.
- Leave a new site without the pages its features need (sign-in, account, cart, checkout, search, the e-mails), whichever start is chosen.
- Add a template or change a template file from installer work: design template plans are paused (`workflow/coordinator-no-plans.md`).
- Show a starter folder's name (`english_default`, or a `turkish_default` a running site still has); the new-site card carries it (`install-baseline-path.md`).
- Break the command line installation or a continued run: the form's field names, the requests and the run's stream stay as `install/index.php` checks them.

## How is a new part added?
- A step's or state's drawing goes into `includes/install/<part>.php` as `pg_install_ui_*()`, its style into the installer block of `backend.src.css`, its script into `assets/js/pg_install.js`; texts through `lang()` with their Turkish; a test in `tests/installer_*_test.php`.
- A last step that needs the site in place joins `pg_install_owed_keys()` (`install-owed-steps.md`).
