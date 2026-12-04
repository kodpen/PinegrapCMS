---
name: custom-form-awaits-reply
description: custom_form_pages.awaits_reply (2026.11.0, 11.0.312): 1 waits for a reply, 0 does not, 2 not chosen (default); carried by a copied form and a template's form
module: custom_form
---

## What does the column hold?
- `custom_form_pages.awaits_reply` TINYINT NOT NULL DEFAULT 2: 1 the form's submissions wait for a reply, 0 they do not, 2 not chosen.
- Not chosen means the fields decide: a form with a text area field waits (owner 2026-12-04, `workflow/decisions-made-product-160.md`). A content form (blog form, collection) waits for no reply whatever the column holds.
- Default 2, so the step rewrote no row and a new form starts by the same rule.

## Where is it added?
- Step `upgrade_2026_11_0_form_awaits_reply()`, label 11.0.312, with `install_add_column()`; skipped when the table is missing. Files land before the upgrade, so writers probe `pg_cf_awaits_reply_ready()` first.

## How is a value stored?
- `pg_cf_awaits_reply_value()` (`includes/fn/custom_form.php`, pure): 1 / '1' / true is 1, 0 / '0' / false is 0, anything else is 2.

## Who carries it?
- A duplicated page's form: `pg_cf_copy_form_settings()` copies the row with every column (`SELECT *`, `pg_cf_copy_row()`), so the value goes with it.
- A template's form: an `'awaits_reply'` key in the page's `form` settings is written by `pg_cf_write_form_settings()` when the column is there. A form whose settings lack the key keeps what it holds. No template sets it yet.

## Who reads it?
- Nobody yet. The rule and the readers (unanswered counts, the "Waits for a reply" switch) come with FN5 of `plans/forms-counted-right.md`.

## Tested?
- `tests/custom_form_awaits_reply_test.php`: the stored value, the copy, the template write, the step.

Related: docs/memory/designer/custom-form-model.md, docs/memory/plans/forms-counted-right.md
