---
name: custom-form-other-reworded
description: The "Other" option of a designed form given another text: its earlier answers stay its own (rules.other.earlier), who reads them, a site reworded before that, a renamed ordinary option
module: custom_form_kind
---

## What happens to the earlier answers when "Other" is reworded?
- They stay the option's. An answer is stored as "<the option's text of its day>: <typed text>", so the design save keeps the texts the option had in `form_fields.rules.other.earlier`, the latest first, at most 20 (`pg_cf_other_keep_earlier()`, called by `pg_cf_sync_page_form()`, PR #19706). No column.
- Symptom before (#19168): each text typed earlier was a bar of its own in Submitted Forms › Summary, and Edit Submitted Form marked it "(not in the list)".
- The stored answers are not rewritten: the list, the exports and the API show the text of the day.

## Who reads the earlier texts?
- `pg_cf_other_text()` through `pg_cf_other_labels()` and `pg_cf_other_typed()`, the longest text first ("Other" may be the start of the one it became): the Summary's bar and its latest texts, Edit Submitted Form, the quiz score.
- The box of the question in the advanced filters: today's text or an earlier one finds them all (`ui/submitted-forms-option-filter.md`).

## What about a site reworded before that?
- Nothing says which text the option had, so those answers stay bars of their own. Write the old text back in the designer, save, write the new one, save: both are known then.

## What is not kept?
- The option taken out, saved, and added again under another text.
- On a form name standing on several pages the first page's option decides in the Summary: an answer of a page whose "Other" has another text is a bar of its own.
- An ordinary option renamed: its value is what is stored, and the save writes the options anew, so its earlier answers are a bar of their own and "(not in the list)" on Edit Submitted Form. Only a new text over the same value keeps them; a picture choice has no value box in the Options panel, its text is the value.

Tests: `tests/custom_form_other_test.php`, `tests/form_summary_test.php`.

Related: docs/memory/designer/custom-form-other.md, docs/memory/ui/form-changed-after-answers.md
