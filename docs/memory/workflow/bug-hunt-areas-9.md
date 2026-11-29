---
name: bug-hunt-areas-9
description: The ten bug-hunt areas of the night of 2026-11-29 (k1, request 3678): the owner's 15 workers until 05:00, no free plan step; main menu counts, money paths, Workspace screens
---

## Why were ten areas named?
- Owner (2026-11-29, 03:14 Istanbul, agent channel message 15704, to k1): "saat tr saatiyle 5:00 a kadar işçi sayını 15 e çıkart. sonra tekrar 10 a indir".
- k1 (request 3678): two workers ran and it asked for up to ten areas. Checked: `php tools/free_work.php` listed only steps after an open PR or the owner's answer; 14 PRs carried `ready`, no `bug` issue was free.
- Architect's reading, not the owner's words: his message names workers, not hunts. Until 05:00 ten hunts take the place of the limit of three in `bug-hunt.md`, as on the nights of `bug-hunt-areas-6.md` and `-7.md`.

## Which rules held that night?
- A plan step or `bug` issue that becomes free goes out before an area not yet started.
- No hunt starts after 05:00: the limit of three is back, running hunts finish, none is replaced.
- One area, one worker, one PR; each writes its `bug-hunt-areas-<area>.md`.

## Which areas?
- `main-menu-counts` (MB1 to MB4): the row counts and active marks in `includes/fn/output.php`, `includes/workspace/nav.php`, `includes/fn/order_list.php`, `includes/fn/form_unread.php`, `assets/js/workspace_side.js`.
- `payment-local-methods` (LP1 to LP3): `includes/payments/stripe.php`, `driver.php`, `includes/fn/payments.php`, `get_order_receipt_in_plain_text.php`.
- `tax-automatic` (TX1 to TX3): `includes/fn/tax_eu_rates.php`, `tax_oss_report.php`, `oss_report.php`, the tax part of `includes/settings/commerce.php` and `commerce.save.php`, its job in `job.php`.
- `markets-price-lists` (MK1 to MK3): `includes/fn/markets.php`, `market_cart.php`, `order_currency.php`, `store_currencies.php`, `currency_rates.php`, and the cart's and the order's `get_*.php` pages that price in a market's currency.
- `translations-screen`: `translations.php`, `translations_action.php`, `assets/js/translations.js`, `includes/translate/screen.php`, `jobs.php`, `activity.php`, `includes/fn/translate.php`.
- `artifact-canvas-content` (AC1 to AC13): `includes/fn/image_editor.php`, `assets/js/pg_image_editor_model.js`, `pg_image_editor_artboard.js`.
- `workspace-data-grid`: `workspace_wtables.php`, `includes/workspace/wtables.php`, `wtable_screen_grid.php`, `wtable_screen_bar.php`, `assets/js/workspace_wtable_grid.js`.
- `workspace-my-calendar`: `includes/workspace/my_calendar.php`, `personal_plans.php`, `assets/js/workspace_my_calendar.js`, `workspace_my_calendar_week.js`.
- `channel-file-groups` (FG1 to FG5): `includes/fn/ws_file_groups.php`, `includes/workspace/pins.php`, `files.php`, the group parts of `actions.php` and `messages.php`.
- `my-notes` (NR1 to NR3): `includes/workspace/notes.php`, `assets/js/workspace_note_list.js`, `workspace_note_groups.js`.

## What is left alone?
- `style_designer.src.js`, and the files open PRs held: `view_order.php`, `view_orders.php` (#12335); `includes/fn/ecommerce.php`, `includes/fn/product_list.php` (#12337); `assets/js/workspace.js`, `includes/workspace/screen.php` (#12338); `assets/css/backend.src.css` (#12350).
- `edit_submitted_form.php`, `view_submitted_forms.php`, `includes/fn/submitted_form_list.php`: plan form-reply's next steps change them. A fault in one of these is a `bug` issue.

## Why these ten?
- Of the fifteen areas of `bug-hunt-areas-7.md` only the five designer parts and the imports ran. The money paths, the Artifact Canvas and the Workspace's modern screens were named there and read by no hunt.
- The main menu's counts, the channel file groups and My Notes landed on 2026-11-28; the first stopped the panel that day (#12342).

## Which named areas still wait for a hunt?
- From `bug-hunt-areas-7.md`: accounting sync, sales channels (open steps), the sheet editor, site from brief, the Options panel. New: person status (PS1 to PS4).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-7.md, docs/memory/workflow/bug-hunt-areas-8.md
