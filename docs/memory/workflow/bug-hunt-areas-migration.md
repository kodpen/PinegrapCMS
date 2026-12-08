---
name: bug-hunt-areas-migration
description: Bug hunt of the Migration screen (2026-12-08): four fixes (refused file names, overwritten files, files of a failed design, page type properties), what read clean, what is left
module: site_migration
---

## Which area was it?
- The Migration screen: `migration.php`, `includes/fn/site_migration.php`, the source's `get_designs`, `get_folders` and `get_pages` answers, and where they call `pg_design_template_build()` / `pg_design_template_install()`.

## What was fixed?
- A carried managed design file named with a refused extension inside it (`shell.php.js`) was written into the files directory: `pg_migration_design_entry()` drops it by `pg_upload_name_blocked()`, as it already did for the asset lists.
- A carried design's inline CSS/JS asset overwrote a target file with the same name (the install writes every inline asset under its name): `pg_migration_design_asset_free_names()` renames a taken one first.
- A design whose install failed left its managed files in the file manager: they are written after a successful install.
- Page type properties went into the INSERT as the source sent them: any key became a column (a newer source's extra column stopped the run with "Query failed." after the pages were written), and their ids named the source's rows. `pg_migration_page_type_properties()` keeps the target's columns, maps page ids, zeroes other ids.

## What was read and found clean?
- The password handling, URL check and error suffix (`ui/migration-screen.md`); the skipped Recycle Bin, Drafts and Workspace subtrees in `get_folders`, `get_pages` and the design export; the design-only folder skip; folder order (parents first by level); the `get_designs` gate (role 0-1, read-only); the managed-file read on the source (design files only, withheld names kept back).

## What is left?
- Issue #14277: opening any design template overwrites a site file named like one of its inline assets (`pg_design_template_install()` in `designer.php`, held by #14261).
- A widget setting or tree value naming a page outside the design keeps the source's id (`pg_dtc_tokenize_config()` keeps such ids for a template reopened on its own site); on another site it names an unrelated page. Not changed: it needs a rule for what a carried design does with them.
- Form fields are not carried by the classic copy, so a form list view's field ids become 0 rather than pointing at nothing.
