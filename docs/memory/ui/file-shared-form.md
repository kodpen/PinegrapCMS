---
name: file-shared-form
description: add_file.php draws the File Access Control and Description cards through includes/forms/design_file_form.php; what the screen keeps
---

## What is shared?
- The two cards of `includes/forms/design_file_form.php` (`ui/design-file-shared-form.md`), loaded with `require_once` after `validate_area_access()`. Done in #2971.
- Upload: `pg_design_file_form_access_card(select_folder($folder_id, 0), array('design' => ($user['role'] <= 1), 'design_checked' => false))` and `pg_design_file_form_description_card()`.
- The Design File switch shows for role ≤ 1 only; `design_checked` (default true for the design file screens) leaves it off for a new upload.
- Edit File used the same cards until it was retired (`ui/edit-file-retired.md`).

## How is Upload File laid out?
- The design file screens' row (`pg_design_file_form_layout()`, `ui/edit-screen-wide-layout.md`), as `add_design_file.php`: form column Files To Upload and Description, status column File Access Control, sticky save bar with Upload. Before, the limits sat loose above the form, the drop card took a full-width row and Access and Description split the next one.

## What stays in the screen?
- The dropzone script and form, the Files To Upload card (the file count and size limits on top, the cloud buttons below), the INSERT loop, the JSON answer, the notices.
- Every query stays in the screen (`db_q_*_test.php` count them; `panel_id_gate_test.php` and `panel_missing_param_test.php` read the gates).

## Which test covers it?
- `tests/file_form_test.php`: the checked, unchecked and absent Design File switch, the screen calling the cards and drawing no folder, design or description field itself.
