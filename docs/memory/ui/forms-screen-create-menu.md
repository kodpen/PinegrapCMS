---
name: forms-screen-create-menu
description: The Forms screen's Create menu (New form, Add a submission), the list's "No form yet." place, and why Add a submission never offers or takes a form whose page is in the Recycle Bin
module: submitted_form_list
---

## What does "Create" on the Forms screen hold?
- `view_submitted_forms.php`, markup from `pg_submitted_form_create_button($may_design, $add_url)`. For a person who may add a visual page (`pg_designer_is_full()`, administrator and designer, as Pages › "Add Page"): a menu of two rows, "New form" and "Add a submission". For anybody else the single button "Add a submission".
- "New form" is `data-pg-design-target="add" data-place="form"`: the design chooser (`pg_designer_target_modal()`, printed on the screen only for that person), titled "New form". The chosen design opens with a new page tab that already holds a Custom Form block (`designer/designer-start-place-form.md`).
- "Add a submission" goes to `add_submitted_form.php`, with `?page_id=` of the form the list is filtered to; a filtered form that is gone or in the Recycle Bin is not passed, so the picker opens.
- Before this (plan create-screens-first-use, FD1), "Create" only added a submission by hand, and nothing on the screen started a new form.

## What does the list show on a site with no form?
- When no custom form is live (`pg_submitted_form_live_forms()` empty), the list's empty place (`$list_source['empty']`) is "No form yet." with a "New form" button for the same person (`pg_submitted_form_list_no_form_empty()`). It shows only while the list has no row.

## Which forms take a new submission?
- With no form to add to (only "-Select-" left: a site with none, or a User who reaches none), the card says "No form yet." with "New form" by the same right and there is no Continue (`pg_submitted_form_add_picker()`, pure). Before, an empty pick list's Continue drew the same screen again.
- `add_submitted_form.php`'s picker lists `pg_submitted_form_live_forms(pg_submitted_form_list_custom_forms())`: the forms whose page is in the Recycle Bin (`binned`) are left out. Symptom fixed: on dev the picker offered 21 forms, 14 of them binned.
- A `page_id` of a binned form (a link, a post) goes back to the picker with "This form is in the Recycle Bin. Restore its page first." (`pg_submitted_form_add_refusal($folder_id, pg_recycle_bin_folder_ids())`).
- The Forms screen's own filter is not changed: binned forms stay there, last and marked, because their submissions are still listed.

## What is the screen called?
- `add_submitted_form.php`'s title, heading and breadcrumb read "Add a submission" (was "Add Submitted Form").

## What else did the step change on the screen?
- The toolbar's Import, Export and Delete All Forms are look A ghost buttons (`pg-button pg-button-ghost`, Delete in `fg-emphasis-danger`). The design chooser's Cancel and Continue stay `btn` buttons: `tools/bs6_switch_texts.txt` pins that dialog's markup (`tests/bs6_switch_test.php`), so they change with every screen that prints it, not here. The selection bar's "Delete Selected" keeps the classes every list screen's bulk buttons share.

Tests: `tests/submitted_form_create_test.php`.

Related: docs/memory/ui/submitted-form-shared-form.md, docs/memory/designer/designer-start-place-form.md
