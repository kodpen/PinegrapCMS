---
name: bug-hunt-areas-short-link-quick-edit
description: The bug hunt of the Short Links list quick edit (2026-12-06, #14068): the two faults fixed, what was read clean, what was left open
module: short_link_list_edit
---

## Which area was hunted?
- The Short Links list (`view_short_links.php`) and its quick edit, `includes/fn/short_link_list_edit.php`: each field per destination type, the checks and save through the screen's own form code (`includes/forms/short_link_form.php`), renames and their clashes, the same value again, rights per row. Earlier: `bug-hunt-areas-short-links.md` (#12919), `bug-hunt-areas-list-table-quick-edit.md`.

## What did it fix?
- A destination type change to one whose target the link lacks (page to Product, Product Group or File; URL or file to Page) posted the stored 0 as the target, so the screen's check said "The product does not exist." or "The chosen file could not be found." instead of "Product is required."; the 0 is now posted empty, as the screen's pickers post it.
- The same value again was saved again: a new Last Modified, a Site Log line, and a stored value a later rule refuses (a URL with a space) was refused though unchanged. `pg_short_link_quick_same()` answers the row as stored and writes nothing; a name is compared as stored, so a pasted address of the same name is no change.
- Tests: `tests/short_link_list_edit_test.php`.

## What was read clean?
- Rights per row: managers and up (`pg_list_edit_request()`), as `edit_short_link.php`, which has no folder check either; the page pickers offer only pages the user may edit, a cell whose stored choice is not offered stays text.
- Renames: read as a pasted address, the name rule, `check_name_availability()` ignoring the link itself, the message for a name a binned link holds; the pattern flag and answer follow a renamed `*` name; the Visit cell is redrawn.
- A binned link is "Record not found." (the list's live filter); a binned destination the link already has may stay; a cell drawn for the old type's field is refused after a type change; the tracking code is kept only for page types.

## What was left open?
- On a wildcard link How it answers offers "Show the destination"; the screen disables it, the quick edit saves it as the stored 301/302 without a word (`pg_short_link_form_posted_answer()`), and the cell shows the stored answer again. Not changed: the answer is redrawn, so the user sees it.
