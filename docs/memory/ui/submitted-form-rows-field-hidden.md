---
name: submitted-form-rows-field-hidden
description: A rows field on an edit of a submitted form: when a rule hides a required one, when its empty list is not written, and which rows a visitor's save changes
module: collection_rows
---

## Who is not asked for a required rows field the form's rules hide?
- Nobody who edits the record, a visitor on a Form Item View page included. Before, a visitor was refused with "Please add at least one row to …" for a field they never saw. (#20869)
- `edit_submitted_form.php` hands `$spared_fields` (id => whether no answer row is stored) to `pg_coll_rows_screen_check()`.

## Can a visitor hide a required field by what they post?
- No. The server works out what is hidden from the form's rules (`pg_submitted_form_rule_hidden()`) over the answers this save will store.
- An answer the save does not write (an office use only field for a visitor, a field the page does not offer, a type the save passes over) counts as stored, whatever was posted (`$not_written`, `$not_offered`).
- An answer that is no option of its field is refused by the option check.

## What happens to rows a hidden field already holds?
- They stay: a list that is not posted, or posted as it was, changes nothing.
- An empty list posted by a visitor for a hidden required field that holds rows is refused. Staff who empty it on purpose delete the rows.

## When is an empty list not written?
- When the save does not ask for the field and no answer row is stored, required or optional: an empty answer row would read as "asked and left empty".
- Still written as empty: an optional field no rule hides, when a visitor's hand-written edit form posts `rows_<id>` as `[]`, or when the record is incomplete.

## Which rows does a visitor's save change?
- A visitor's save changes only the rows their own record lists. (`pg_coll_rows_visitor_values()`, `pg_coll_rows_write()`)
- A visitor who removes their last row leaves a field that is not required empty; a required one is refused.

Tests: `tests/submitted_form_destination_test.php`.

Related: docs/memory/ui/submitted-form-save-destination.md, docs/memory/designer/collection-rows-editor.md, docs/memory/core/form-item-view-own-edit-form.md
