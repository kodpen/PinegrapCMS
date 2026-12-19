---
name: install-starter-leftovers
description: ND10: which starter menu items, common regions and folders a template at installation takes after the starter's pages, and what keeps each
module: install_starter_leftovers
---

## Which menu items, common regions and folders go? (ND10)
- Only rows the starter had (ids read before the template is written, `pg_idt_starter_rows()`); the pickers are pure, in `includes/fn/install_starter_leftovers.php`, tested in `tests/install_starter_leftovers_test.php`.
- Menu item: goes when it carries no link and links to a gone page (by id or a `{path}<page name>` address), had sub-items (a heading, a `#mega-menu`/`#title`/`#hide` column) or sits under an item that goes. It stays while it or an item under it links to a kept page or has another address; a heading standing alone stays.
- Common region: goes when no page style's code or tree, no kept page's region or tree and no shared component's tree names it (`<cregion>` tag or `regionName`), directly or through a used designer region; a region a shared component draws (`common_region:<id>`) stays.
- Folder: goes when nothing names it (every whole-number `folder`, `*_folder`, `*folder_id` column outside `folder` and `aclfolder`: pages, files, products, upload folders, config's Recycle Bin, Drafts and private folders) and every folder under it goes; never the root.

## Why?
- Census ND1 measured 106 of 148 menu items linking to removed pages (dead rows in the menu editor), 169 common regions used by no page and most starter folders left empty (`new-site-census-leftovers.md`). The plan's ND10 takes them; sample products, contacts, calendars and files stay.
- Only at installation, in the second request (`includes/install_design_template.php`), and only for a note written before the baseline path: a template site now starts from the baseline and has no starter rows (`install-baseline-path.md`). The command line installation, a restored backup and the classic sample site write no template and take none of it.

## What must the next change keep?
- A new column naming a folder is read only when called `folder`, `*_folder` or `*folder_id` (`pg_idt_held_folders()`).
- A new place printing a common region goes into the texts `pg_idt_remove_starter_leftovers()` reads, or a used starter region is taken.

## Which schema do the page guard tests read?
- `test_install_starter_clears_every_page_setting` and `test_install_starter_takes_every_row_of_a_removed_page` read `_idt_schema_columns()`: `includes/install/baseline.sql` plus, without a database, the migration file of every `versions.php` row after the baseline's `-- version:` (the open version).
- Why: the baseline records the last release and is rebuilt only at a release (`install-baseline-build.md`), so a `page_id` table or `*_page_id` column an open-version step adds passed CI until then (#16829).
- Read calls: `install_create_table()` (columns of its `CREATE TABLE`), `install_add_column()`, `install_add_columns_instant()`, `install_rename_column()`, `install_rename_table()`. A table or column given as a literal, a variable assigned one or a `foreach` over a literal array is resolved; any other shape fails the test with its line, never skipped.

Related: docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/design-template-install-at-setup.md
