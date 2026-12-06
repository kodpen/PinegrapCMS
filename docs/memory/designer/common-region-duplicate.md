---
name: common-region-duplicate
description: Duplicate Common Region: a converted region's copy is converted too, both or neither (#13924); a designer region id is handed to Duplicate Designer Region (#14010)
module: common_regions
---

## What does Duplicate make of a converted region?
- Architect (2026-12-06): a converted copy showing what the site shows now; refusing Duplicate was not chosen (decisions list, PR #13928).
- `duplicate_common_region.php` makes the new row as for any region; the source row's kept content (the undo, `common-region-to-shared-component.md`) becomes the copy's own undo.
- Then `pg_common_region_duplicate_component()` (`includes/fn/common_regions.php`) copies the source component's tree and description into a component named after the new region, tied to its id (`pg_common_region_component_category()`), `content_editable = 1`.
- Grants: the users granted the source component are granted the copy, as a conversion carries the region's grants.

## Which insert makes the component?
- `pg_shared_component_insert()` (`includes/fn/designer.php`), the one the panel's `shared_component` / `create` runs for the Page Design Studio's copies (`_swForkForThisPage()`). It uses `db_q()`, so a failed insert answers null instead of ending the request.

## What when the copy cannot be made?
- Both or neither: no content-editing schema, an empty tree or a failed insert deletes the new row (`pg_cregion_delete()`) and the screen says "The common region was not duplicated: its shared component could not be copied."

## What of a designer region's id?
- Read before anything is written: `cregion_designer_type = 'yes'` goes to `duplicate_designer_region.php` with the session token, which makes a designer copy (#14010). Duplicate Designer Region hands a common region back the same way (#14006); each sends only the other's type, so no loop.
- Before #14010 a stale link or hand-typed id made a common region holding the designer region's code (scripts, PHP), opened on Edit Common Region where managers (role 2) could edit it as page content.

## What did it do before, and who may?
- Before the fix the copy was a plain region showing the pre-conversion content on the site and in the list's Content Preview; copies made then stay as they are.
- Who may: as for any region (designer role). The Duplicate link on Edit Common Region is unchanged.

## Tests?
- `tests/common_region_duplicate_test.php`: the copy's row (pure) and source pins of the order (type hand-over, lookup, row, copy, delete, refusal). The DB path needs a database.
