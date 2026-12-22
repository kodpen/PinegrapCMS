---
name: submitted-form-edit-look
description: Edit Submitted Form in look A (FD3): its pills, status lines (pg-kv), field parts, file box and History card, which old classes stay for scripts and errors, what was left
---

## Which look A parts does Edit Submitted Form draw? (#17894)
- Pills: `pg-pill`, tones as on the Submitted Forms list: Complete and Paid teal, Incomplete and Unpaid amber. Status lines: `pg_submitted_form_status_row($label, $value)` inside `<dl class="pg-kv">` (Add Submitted Form, the Reply card and the "Row of" line too).
- Fields: `.form-label` / `.form-control`, styled by the shared edit rule (`look-edit-field.md`); a group's question is `legend.form-label`; its tick boxes carry `check pg-checkbox`: `.check` stays, the rose edge after an error is on it. Radio buttons keep `.radio` (no recipe draws one).
- File upload and signature boxes are `pg-card-inner p-4`; a stored file is a quiet button whose name is cut with "…" on a phone; Delete File is a `pg-switch`.
- History (`includes/fn/record_revisions.php`): a `pg-card` with `pg-embedded-table` tables; Compare ghost, Load and Load revision quiet, as Save is the screen's one fill.
- The save bar's buttons keep `btn btn-solid theme-*`: the bar's rules draw them by role, and Return finds Save by those classes (Ctrl+S presses the one marked `data-pg-save-shortcut`: Save, or Save for Later on an incomplete record; `save-shortcut-screens-left.md`) (`look-edit-screens.md`, `save-bar-helper.md`).
- Left: fields keep three in a row (`md:col-6 lg:col-4`), not the spans of `look-field-widths.md`: the site's own form decides what stands there. Tests: `tests/submitted_form_edit_look_test.php`.

Related: docs/memory/ui/submitted-form-layout.md, docs/memory/ui/look-edit-field.md, docs/memory/ui/look-kv-list.md
