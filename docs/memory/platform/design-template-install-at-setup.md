---
name: design-template-install-at-setup
description: The installer's Design step installs a template: the two requests, StyleDesigner.starterTree() API, home/staff keys, starter removal and preview lists
---

## How does the installer's Design step install a template?
- Step 4 "Design": a template from `pg_install_ui_design_templates()`, the classic sample site (`standard`) or "later" (`install-design-later.md`). A template site starts from the baseline and nothing is removed (`install-baseline-path.md`); only a note from a starter site removes the starter (`install-starter-leftovers.md`). The template is published as the new design, its home page the site's.
- The step's screen: `install-design-step.md`.

## Why are there two requests?
- `pg_design_template_install()` does NOT run in the install request: it relies on constants `init.php` defines from config.
- Install leaves an owed note (`install-owed-steps.md`) (`data/temp/install_design_template.json`, hash of the key); the wizard fires a second request `install/index.php?install_action=design_template`. At the very top of the file this is handed to `includes/install_design_template.php`, where `init.php` loads (`NON_ROOT_INDEX`, `SOFTWARE_LANGUAGE` = initial language).
- Do not add install code in front of that branch.
- A third request, `install_action=search_index`, writes the new pages' site search lines behind the finished screen (`designer/site-search-new-design.md`).
- Nobody is signed in there, so a check of the signed-in person's rights answers no: the forms' upload folders were saved as 0. `pg_idt_set_upload_folders()` writes them afterwards (#19309).

## What must be remembered about starter widgets?
- Layouts of `'tree' => 'starter'` widgets exist only in JS: the wizard loads `style_designer.js` and calls `StyleDesigner.starterTree()`. Public API: never removed or changed.
- A new starter widget needs no install work (`pg_design_template_starter_kinds()` reads it).

## Which keys and lists must stay in sync?
- Template home page = the page with `key => 'home'` (else the first page); admin landing page = the `key => 'staff'` page.
- A new table with a `page_id` column goes into `pg_idt_page_row_columns()` (or the test's kept list), a new page setting into `pg_idt_page_setting_columns()`; `tests/install_starter_leftovers_test.php` fails until it does (`starter-removal-hunt.md`).
- The live preview in the design step renders without a database (`pg_design_template_preview_html()`), only from the trees in the template file. The template's fonts and User Styles are printed last (`_pg_tpl_preview_assets()`). A node that needs the database can hang it: exclude its page in `pg_design_template_preview_pages()`.
- The tour's E-mails group comes from `pg_design_template_email_pages()`: forms' `notify_page_id` / `confirm_page_id`, comments' `email_page` setting, and widget-setting keys ending in `_email_page_id` (also the account e-mails `welcome_email_page_id`, `reset_email_page_id`). A new email link in a template that follows one of these names shows up in the preview automatically.

## Why does the installed design get Bootstrap rows in its CSS list?
- `pg_design_template_install()` passes the template's `assets` 'css' through `pg_design_template_asset_sentinels()`: a list without a `bootstrap-css` row gets that row and `bootstrap-icons` in front, as the editor's `_ensureBootstrapSentinels()` adds them on load.
- Without them `get_page_content.php` adds Bootstrap, the look and the palette before `</head>` after `pg-user-styles`, so a template's own `body { font-family }` lost to Bootstrap on the installed site while the preview showed it. A template made from a design already has the rows; the `custom` framework gets none.

## Does a one-story band preview three stories?
- It does not when the list has `max_results` 1: the DB-less preview draws a row a sample, three at most ([[design-tour-samples]]). `pinegrap-magazine` also hides rows 2-3 of its band with its own CSS (`.pm-one`).

Related: docs/memory/platform/install-starter-leftovers.md, docs/memory/designer/design-templates-file-format.md, docs/memory/designer/design-templates-rows.md
