---
name: form-field-errors
description: Which controls a refused server submission marks (is-invalid, aria-invalid, linked invalid-feedback) on designed forms, member widgets and classic liveform fields (#4458).
module: custom_form
---

## What does a refused submission mark on a designed form?
- Every control of a failed field gets `is-invalid` and `aria-invalid="true"`; one `div.invalid-feedback.d-block.pg-inline-feedback` with the message as plain text and an id is added after the field's last control (after a `<label>` right behind it, so a check box keeps its label; a check box or radio inside a `form-check` row gets it last in that row, after a privacy link, PR #4567 for #4544), and every control names it in `aria-describedby` (an existing hint id is kept first).
- A table question row's radio gets the text last in the row's statement `th`, a ranking's pick list right after its `ol` (never inside a row whose line it would break).
- Feedback id: `<first control id>-feedback`, else `pg-field-<name>-<n>-feedback`. A message `''` marks without a text.
- Before #4458 only the alert box listed the errors; the fields carried nothing (accessibility report rule `a11y_error_association`).

## Where is it applied?
- `pg_form_mark_invalid_controls($tree, $errors)` (`includes/fn/custom_form.php`, pure; tests `tests/form_invalid_controls_test.php`). `$errors` comes from `liveform::field_error_texts()`: failed fields by name with the alert HTML reduced to text (`pg_liveform_message_text()`); the form-wide `''` error is left out.
- Custom form widget: right after `pg_cf_apply_field_bindings()` (controls are named by field id then, as the errors are).
- Member widgets: at the start of `_pg_member_fill_from_form()`, before the skip list, so password fields are marked though never refilled.
- The designed billing, shipping, address book, profile and express order forms mark their phone boxes only (`pg_address_phone_errors_tree_mark()`, `commerce/phone-number-that-can-exist.md`).
- All run before the Messages node consumes the liveform.
- `_pg_member_fill_from_form()` also moves the layout's `autofocus` to the first refused control (`pg_form_focus_refused_control()`). Before #18293 the designed sign-in marked no field and kept the focus on the name.

## And the classic `liveform::output_field()` path?
- The inline text it prints for a failed field has id `<control id>-feedback` (or `pg-field-<name>-feedback`) and the control's `aria-describedby` names it, after any hint given in `aria-describedby`. The designed sign-up's CAPTCHA comes from this path (`get_captcha_fields()`).
- A radio button or check box group gives each option `feedback_id`: the option names that id and prints no text; the caller prints `liveform::field_feedback($name, $id)` once after the last option label (a group's `name[]` is read without `[]`).
- `get_form_info()` does so for classic custom, billing, shipping and product forms (id `<option id prefix>field_<field id>_feedback`). Before, the text came after the box, between a lone consent box and its label, and after every radio button (bug #9033). Custom layouts kept in the database still print it after the control.

## And a site's own layout, filled by `liveform::prepare()`?
- Sign-in, both entrances and Forgot Password: `pg_form_errors_named()` gives the alert an id and each refused field `aria-invalid` and `aria-describedby` to it (#18293).
- The default cards' `pg_secure_field_row()` puts the help's id and the message's id in one `aria-describedby`. The sign-in question screen and `mfa.php` name their alert too.

## What does a required lone check box say?
- `pg_cf_required_message()` (`includes/fn/custom_form.php`): a `check box` field with at most one option (a consent) says "Check this box to continue."; any other required field "<label> is required.". Before PR #4567 a consent repeated its whole sentence plus "is required." (#4544).
