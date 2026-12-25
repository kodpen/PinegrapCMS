---
name: form-item-view-closed-form
description: While a form is switched off a page's edit rights change no sent answer; staff and a Form Editor go on; the function that decides, the doors that ask it, what is not covered (#20797)
module: form_answers_closed
---

## Who changes a sent answer while its form is switched off?
- Owner (2026-12-25): a closed form always refuses it. There is no setting, column or migration step for it.
- One rule: what staff opened by name for one record goes on; what a sender may do by the page's general right is refused.
- Staff (whoever manages the form) go on in the panel, on Edit Submitted Form and with an API key that has the right.
- Both edit rights of the Form Item View page are refused, "Allow submitter to edit" and "Allow any registered user to edit", on every page that shows the record. Before, a sender could rewrite an answer after the closing day (issue #20730).
- A deletion by the sender is a change too and is refused the same way.
- Switching the form on again gives the edit back as it was; nothing is stored about the time it was off.

## Which function decides?
- `pg_form_answers_closed()` (`includes/fn/form_answers_closed.php`, pure); `pg_form_answers_closed_sentence()` is what the refused person reads. A new way for a sender to change a stored answer asks these, never `enabled` itself.
- A form whose row is gone is not "switched off" and refuses nothing.

## Which doors ask it?
- `edit_submitted_form.php` posted from a page, save and delete, through `pg_submitted_form_item_view_edit_refusal()` ('closed'); edit forms written by hand post there too.
- `get_form_item_view.php`: no Edit button and no edit form; the sentence stands at the button's place, below a custom layout. It costs no query of its own.
- The Site API and MCP write records only for an owner who manages the form, and the storefront API has no route for them. `custom_form.php` refuses every post to a form that is off, a quiz sent again too.

## May the record's Form Editor go on?
- Yes, to edit, also one who sent the record: the save rests on the editor's right. No editor deletes.
- This holds while only staff write `forms.form_editor_user_id`: Edit Submitted Form (`$submitted_forms_manager`) and the list's quick and bulk edit (`pg_submitted_form_quick_write()`). A new writer that acts for a visitor would open closed forms.

## Does a correction link work while the form is off?
- Yes. "Send a correction link" of an application programme opens only the fields staff named, for one entry, is logged and ends with the programme's own period; neither it nor `application_fix.php` reads the form's switch.

## What does the person see?
- One sentence in place of the edit, only where the edit would be offered with the form on; a posted save is refused with the same sentence.
- "Enable Form" in the form's settings says that senders cannot change their answers while it is off, so a site that keeps ads or profiles on a closed form learns why the edit is gone.

## What is not covered?
- A request to erase personal data goes through its own door as before.
- Comments and other things that are not the answer stay as they are.
- An incomplete record is a draft, not a sent answer, also when staff took a sent one back to Incomplete for its sender to correct.
- A product set to update a submitted form writes the values staff chose in the product, also while the form is off: the order is paid by then.

Tests: `tests/form_answers_closed_test.php`.

Related: docs/memory/core/form-item-view-edit-access.md, docs/memory/core/form-item-view-offered-fields.md
