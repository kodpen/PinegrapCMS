---
name: submitted-form-page-edit-was
description: A form item view page's edit form posts "_was" values and keeps a colleague's change, hook code still writes; a pick list with several choices can be emptied (#18914, #18913)
---

## What does the edit form of a form item view page post?
- Each field it draws (`get_form_item_view.php`, `?edit_submitted_form=true`) with a hidden `<field id>_was`, as Edit Submitted Form does ([[submitted-form-opened-earlier]]): a field nobody touched there keeps what a colleague stored meanwhile. Before, the second save put every opened value back.
- Only the fields drawn have one: a field outside the page's layout, or an office use only field the reader does not get, has neither a field nor a `_was`.
- A form of a design's own that posts no `_was` saves every posted field, as before.

## What of the page's hook code?
- It runs after the kept answers are put in, so it reads what is stored now. A value it changes is written, also in a field the save would have left alone (`pg_submitted_form_untouched_by_hook()`).

## How is a pick list with several choices emptied?
- A list without a selected choice posts nothing, and the save replaces only posted fields: "The form has been saved." and the old choices stayed. `pg_submitted_form_group_hidden_field()` now puts its hidden field before such a list on a saved record too, in the panel and on the page. The emptied list is stored empty; a required one is refused.
- A radio group on a saved record still has none: a browser cannot empty it.

Tests: `tests/submitted_form_page_edit_was_test.php`.

Related: docs/memory/ui/submitted-form-opened-earlier.md, docs/memory/core/form-item-view-edit-access.md
