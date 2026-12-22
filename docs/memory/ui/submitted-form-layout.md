---
name: submitted-form-layout
description: The submitted form create and edit screens on the wide edit layout: Form Data, a sticky Summary/Form Editor/Details column, the offline payment button's own form
---

## How are the screens laid out?
- The wide edit layout (`edit-screen-wide-layout.md`, B11 of the Bootstrap 6 redesign). `includes/forms/submitted_form_form.php`: `pg_submitted_form_layout($form_column, $status_column, $buttons)` puts the Form Data card (`pg_submitted_form_data_card()`, a loaded revision's notice above the fields) in the form column, cards from `pg_submitted_form_status_card()` with `pg_submitted_form_status_row()` lines in the sticky status column, and the buttons in the sticky save bar. Tests: `tests/submitted_form_form_test.php`.

## What does each status column hold?
- Edit: Summary (status, reference code, custom form, quiz score, payment, submitted and last modified, the workspace button), Form Editor (the username box), Details (address name, tracking and affiliate codes, referring URL, member id, IP address). The former full-width Form Properties card and the reference/submitted lines above the form are gone. The revision history stays full width under the form.
- Create: Summary (custom form) and Notifications (the send switch). The first step, picking the custom form, keeps its one card.

## Which look A parts does Edit Submitted Form draw?
- Pills: `pg-pill`, tones as on the Submitted Forms list: Complete and Paid teal, Incomplete and Unpaid amber. Status lines: `pg_submitted_form_status_row($label, $value)` inside `<dl class="pg-kv">` (Add Submitted Form, the Reply card and the "Row of" line too).
- Fields: `.form-label` / `.form-control`, styled by the shared edit rule (`look-edit-field.md`); a group's question is `legend.form-label`; its tick boxes carry `check pg-checkbox`: `.check` stays, the rose edge after an error is on it. Radio buttons keep `.radio` (no recipe draws one).
- File upload and signature boxes are `pg-card-inner p-4`; a stored file is a quiet button whose name is cut with "…" on a phone; Delete File is a `pg-switch`.
- History (`includes/fn/record_revisions.php`): a `pg-card` with `pg-embedded-table` tables; Compare ghost, Load and Load revision quiet, as Save is the screen's one fill.
- The save bar's buttons keep `btn btn-solid theme-*`: the bar's rules draw them by role, and Return finds Save by those classes (Ctrl+S presses nothing here: Save is not named `submit_save` and carries no `data-pg-save-shortcut`) (`look-edit-screens.md`, `save-bar-helper.md`).
- Left: fields keep three in a row (`md:col-6 lg:col-4`), not the spans of `look-field-widths.md`: the site's own form decides what stands there. Tests: `tests/submitted_form_edit_look_test.php`.

## Why does Record an offline payment carry a form attribute?
- It stands under the Summary's lines, first of its buttons, inside the screen's own form, and a form inside a form is dropped by the browser. The button posts the empty `#pg_record_offline_payment` form printed after the screen's form (`form="pg_record_offline_payment"`), with the token and the id.
