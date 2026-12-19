---
name: starter-removal-hunt
description: Bug hunt of the starter site removal (PR #16773): KVKK page setting, drafts and translations of removed pages, schema guard tests, what read clean and was left
module: install_starter_leftovers
---

## Where does the removal run today?
- `tools/build_install_baseline.php` on every baseline build, and the design template's second request only for a note without `baseline` (a package without `includes/install/baseline.sql`, or a state written before IB5) (`install-baseline-path.md`).
- `includes/install/baseline.sql` holds rows only in `config`, `folder` and seven lookup tables; its page settings are 0.

## What did the hunt fix? (PR #16773)
- `config.ecommerce_kvkk_page_id` (KVKK Notice Page, added in 2026.11.0) was not set to 0 with the other page settings.
- `page_drafts`, `page_translations` and `page_item_translations` rows of removed pages stayed; a draft row also kept its starter folder held.
- The lists are now pure: `pg_idt_page_row_columns()` (rows deleted with their page) and `pg_idt_page_setting_columns()` (settings set to 0), in `includes/fn/install_starter_leftovers.php`.

## How is a new column caught?
- `tests/install_starter_leftovers_test.php` reads `includes/install/baseline.sql`: every `*_page_id`, `send_to_page` and `email_page` column of `config`, `products`, `offers`, `calendar_events` must be in the settings list, and every table with a `page_id` column in a list or in the test's kept list (with its reason).
- Kept on purpose: statistics tables, `page_revisions` (its daily sweep and the create side, architect 2026-12-06, #13808), the designer's lock and presence rows (they time out), and records naming a page (`course_lesson`, `application_programs`, `volunteer_programmes`, `email_campaigns`, `experiments`, `design_proposals`, `record_revisions`, `seo_record`, `form_old_address`, `ws_ai_requests`, prototype comments and verdicts).

## What read clean?
- The pure pickers (menu items, regions, folders), ids `intval`ed, table and column names from `information_schema`, every optional table behind `pg_idt_has()`, running twice (every statement matches nothing the second time).
- Region use matches the renderer (`<cregion>` by name, case-insensitive, and designer `regionName`); `<dregion>` code is drawn after the common region pass, so it never prints one.
- No setting names a login, error or system page by id outside the lists; such pages are found by type.

## What was left?
- The second request sets its done flag before the removal: a failed query inside it ends the request with the note left as `.running` (later requests answer `busy`) and the starter's pages live under `pg-starter-<id>` names. Not fixed: only a package without the baseline reaches it.
- `auto_dialogs` of the classic starter name removed pages by address; both are disabled.

Related: docs/memory/platform/install-starter-leftovers.md, docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/design-template-install-at-setup.md
