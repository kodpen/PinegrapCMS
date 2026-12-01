---
name: bug-hunt-areas-form-submissions-2
description: The second bug hunt of forms and form submissions (2026-12-01): the form item view edit gate fixed, what was read clean, what was left
module: custom_form, captcha, custom_form_steps, form_subscription, submitted_form_writes
---

## Which area was hunted?
- Forms and form submissions, after `bug-hunt-areas-form-submissions.md`, `-site-forms-builder.md` and `-form-payment-step.md`; the forms' API (FP) left alone.
- Read: `includes/fn/captcha.php` (no hunt had read it), `custom_form_steps.php`, `form_subscription.php` with `confirm_subscription.php`, `submitted_form_writes.php`, `submitted_form_list_edit.php`, `edit_submitted_form.php`, `add_submitted_form.php`, `delete_submitted_forms.php`, and the submit path of `custom_form.php` (spam, uploads, contact groups, auto-registration, watchers).

## What did the hunt fix?
- Edit Submitted Form posted from a form item view page never asked whether the person may open that page: a member could edit or delete every record of a form through a page in a private folder (`core/form-item-view-edit-access.md`).
- Add and Edit Submitted Form: the upload field broke apart at 390 px and its frame, like the signature's, stood past the other fields (`ui/form-record-upload-field.md`).

## Which screens were opened?
- On the sandbox at 1,440 and 390 px, light and dark (owner 2026-12-01, through the coordinator: a hunt also checks its area's screens): Forms list ([All] and one form), Add Submitted Form (pick and fields), Edit Submitted Form (complete and incomplete), and four site forms (a membership trial, the mailing list, a support ticket, a wait list).
- No overflow, script error or broken drawing besides the upload field. A site form drawn for staff shows no CAPTCHA, as decided (`waf/form-captcha-providers.md`).

## What was read clean?
- CAPTCHA providers: the siteverify outcome (pass, retry, misconfigured, unavailable) fails closed; no token never calls out; a form with an error is not checked; staff exempt; the script printed once.
- Steps: the browser draft never keeps files, passwords, hidden inputs, card fields or the CAPTCHA box; a refused submission opens on its refused step.
- Double opt-in: the signed link (HMAC over contact, group, time and current address), one mail a day per address and group, the confirmation's writes in single statements, a dynamic group given only the opt-in.
- Quick edit on the list: rights on the folder, required fields before Complete, the editor's username as stored.
- Add and Delete Selected: the folder's edit access on every record.

## What was left?
- Replacing a file on Edit Submitted Form deletes the old file before the new one is copied; a failed copy (a full disk) leaves the field empty. Storing first would rename a same-named new file, so it was left.
- A visitor's edit from a form item view is not held to a field's maximum length, pattern or option list, which the site form checks; staff edits are not either. Which edits it holds, and whether a stored value outside the current options passes, needs a decision: issue #12708.

## What was not run?
- No database here: the rule is a pure function with unit tests, the screen a source check and `php -l`.
