---
name: collections-hunt
description: Bug hunt of the designer's collections (rows, site form, pages, references, revisions, History, switch), 2026-12-17: what was fixed, what read clean, what was left
module: collection_rows
---

## What was fixed?
- A Record rows field on a site form drew, asked for and wrote the child collection's office use only fields: a visitor could set an "Approved" column, and a required one refused the form. `pg_coll_rows_spec_shown($spec, $access)` (pure) moves those fields from `fields` to `others` for a viewer without office access; nothing left to fill is `no_fields` (the field draws nothing).
- Used by `pg_coll_rows_site_editor()` (`$staff` from `pg_cf_apply_field_bindings()`), `pg_coll_rows_site_check()`, `pg_coll_rows_screen_check()`, `pg_coll_rows_screen_write()` and `pg_coll_rows_field_markup()` (Add / Edit Submitted Form pass their `$office_use_only_access`). A row's office use only values stay as stored; a new row gets them empty.

## What read clean?
- The rows writer's order of writes and undo, the 100-row limit, foreign and repeated codes, the site check blanking the field's own value, the 256 KB bound, outside writes (`pg_coll_rows_outside_refusal()`), delete with the record, revision Load and the API restore of rows.
- History: list, Compare and Load escape labels and values; `restore_revision` counts only for a record manager and a revision of the item.
- "New collection with pages": designers only, a refused page takes its widget row back, a name clash moves the collection's address on.
- The collection switch: rights checked again on save (`pg_coll_switch_set()`), flags bounded to 100 positive ids.
- Reference choices: complete records only, an office use only Title never labels a choice.

## What was left?
- `pg_record_revision_restore_values()` and `pg_record_revision_restore_files()` do not check their DELETE / INSERT results, so a failed query still reads as a restore. Only a database fault reaches it.
- Rows made from a site form are complete at once, also on Save for later (R7, `collection-rows-site-form.md`).

Related: docs/memory/designer/collection-rows-site-form.md, docs/memory/designer/collection-rows-writer.md
