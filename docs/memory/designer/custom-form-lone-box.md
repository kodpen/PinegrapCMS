---
name: custom-form-lone-box
description: A check box that is its field's only one on a designed form: posted as a list, read as one answer, what it writes to the contact, a ticked opt-in is a yes whatever its value
module: custom_form, form_finish
---

## How does a designed form post one check box?
- As a list (`413[]`): `form_fields.multiple` is 1 for every designed check box. The classic form does so only with two options or more.
- `custom_form.php` reads a list of one of a field with at most one stored option as that value (`pg_cf_lone_box_value()`), before the answers are stored; a group's list stays a list and writes nothing to the contact.

## What did that fix (2026-12-25)?
- A lone box bound to a contact column was taken for a group. A visitor who ticked "Send me news" (E-mail Opt-In) was stored as never asked, one who left it empty as refused: the yes was lost, with its consent_log row. The same for the SMS question and any other column.
- Submissions sent before keep their answer in the submission; staff subscribe those people from a list (`core/lone-box-people-list.md`).

## Which value is a yes?
- For `opt_in` and `opt_in_sms` a ticked check box is a yes whatever its value ("Yes", "on"), but for a value of 0 (`pg_cf_opt_in_answer()`). A list or radio button answers by its value (1).
- A form saved for later and finished reads it alike (`pg_form_finish_answers()`).

Tests: `tests/petition_campaign_test.php`.

Related: docs/memory/designer/custom-form-model.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/form-double-opt-in.md
