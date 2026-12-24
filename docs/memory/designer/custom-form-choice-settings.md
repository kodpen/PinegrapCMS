---
name: custom-form-choice-settings
description: What a designed form's choices keep on a design save: each choice's e-mail address, upload folder and pick list target; renamed, doubled, removed choices; copies (#19113)
module: custom_form
---

## What does a design save do with a choice's e-mail address?
- It stays unless Custom Form Settings change it (`custom-form-choice-mail.md`). `form_field_options.email_address`, `upload_folder_id` and `target_form_field_id` (with its `target_options`) have no place in the markup. `_pg_cf_controls()` gives an option `label`, `value`, `default` only, and `pg_cf_write_field_options()` keeps the stored values for an absent key. A key that is there is written, an empty one clears.
- Symptom before (#19113): every design save emptied all three, so an enquiry no longer reached the person of the chosen branch, and nothing said so. What was emptied then cannot be brought back by the update.

## Which stored choice is a choice of the design?
- The one with the same element in the design (`rules.option_keys`, `form-option-renamed.md`), so a picture choice given another text is itself. Without one:
- `pg_cf_same_choices()`: the same value (among several of one value the same label first, then the order), then the value without case, then the same label if it stands once on both sides.
- Label changed, value kept (what the Options panel does): kept. Value changed under the same label: kept.
- Value and label both new: another choice, starts without an address, unless the editor says which choice it was (`custom-form-choice-mail.md`). An address carried over by position would send one branch's enquiries to another's person.
- Two choices of one value: each keeps its own; an enquiry goes to both, as the mail looks an address up by value. As radio buttons or check boxes one value is one choice, so the first one's address stays.
- Pick list, radio buttons and check boxes in turn: all three kept. Folder and target take effect only where the classic screens use them (folder: single pick list and radio buttons; target: pick list) and are there again when the type comes back.
- A field that becomes another type (text box, ranking) has no choices: the rows go. A choice saved away and put back later starts without an address; nothing stores it meanwhile.
- The folder a choice already has stays whoever saves; only a new folder asks for `check_edit_access()`.

## Which paths save a design?
- The Page Design Studio, templates, the assistant's new form and new collection pages write a form through `pg_cf_reconcile_page_form()`, so one rule holds.
- The API and MCP design tools and an older version put back write the page alone (`pg_designer_save_page()`), never `form_field_options`; the next Studio save writes the form, by the same rule. A copied page: `custom-form-page-copy.md`.
- A classic form turned into design elements keeps its rows, so the same rule holds: `layout-form-choices.md`.
- A widget placed on a second page gets rows of its own there, without addresses; a page duplicated in the Studio takes them along.

## Tests?
- `tests/custom_form_choice_settings_test.php` runs the writer and the copy over SQLite.

Related: docs/memory/designer/custom-form-sync.md, docs/memory/ui/form-option-values.md
