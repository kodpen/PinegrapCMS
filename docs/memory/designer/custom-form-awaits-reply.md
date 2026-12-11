---
name: custom-form-awaits-reply
description: custom_form_pages.awaits_reply (11.0.312): 1 waits for a reply, 0 does not, 2 not chosen (a text area decides); carried by a copied or template form; the rule pg_form_awaits_reply()
module: custom_form, form_reply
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
- The rule `pg_form_awaits_reply($stored, $has_text_area, $is_content)` (`includes/fn/form_reply.php`, pure): content never; 1 and 0 as stored; 2 (or no row, no column, any other value) waits when the form has a `form_fields` row of type `text area`. Its SQL twin `pg_form_awaits_reply_sql()` sits in `pg_submitted_form_list_unanswered_sql()`, so every unanswered count follows: `ui/submitted-forms-answered-filter.md`.
- The switch "Waits for a reply" with the line "Submissions count as not answered until someone replies.": `form-awaits-reply-switch.md`.

## Tested?
- `tests/custom_form_awaits_reply_test.php`: the stored value, the copy, the template write, the step, the spread over a shared form name.
- `tests/form_awaits_reply_test.php`: the rule and the SQL for a contact form, a sign-up form, a form switched each way, the switch's stored choice.

Related: docs/memory/designer/custom-form-model.md, docs/memory/designer/form-awaits-reply-switch.md
