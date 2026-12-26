---
name: assistant-chains-census-forms
description: Census of assistant chains, submissions: contact, group, reply, task, completing, a paid form's payment and receipt; the functions, their refusals and what the form kind lacks
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`.

## What holds for every line?
- Screen `edit_submitted_form.php`: a manager or above, or a user who manages forms with edit access to the form's folder. Kind `form` (`includes/workspace/changes.php`), right `forms` with the same folder access: create, update, delete.
- The functions below take plain arguments and ask no right, unless said.

## A submission taken in: its contact?
- Only Add a submission ("For the customer") ties one: `pg_submission_customer_check()` reads the form object, `pg_submission_customer_tie()` (`includes/fn/submission_customer.php`) writes and makes the contact when none was picked, with no membership or mailing list.
- An existing submission has no button for it. Kind: `contact_id` on `form` create alone; a `contact` create ties no submission. Missing: a contact tied to a stored submission.

## The contact's group?
- Kind `group_members`: there, through `pg_contact_group_members_check()` and `pg_contact_group_members_write()` (`includes/fn/contacts.php`), right `contacts`. Refuses a group filled by rules. Joining may start campaigns and flows, which leaving does not call back.
- A contact made in the same answer can be named in `add` (`new:<name>`, the start file).

## The reply?
- "Send reply": `pg_form_reply_send()` (`includes/fn/form_reply.php`), answers '' or the reason. Mails at once, no way back.
- Only the screen asks whether a colleague answered meanwhile: `pg_form_reply_newer()`, `pg_form_reply_request_newer()`. A chain asks both before it sends.
- No kind: `mail_reply` needs a conversation of the mailbox.

## A task for a colleague?
- Kind `task`: there; its `refs` can tag the submission. Way back: the bin.

## Complete?
- The screen and the list: `pg_submitted_form_complete()` (`includes/fn/submitted_form_list_edit.php`) checks the required fields, then runs `pg_submitted_form_completed_actions()`, the form's own e-mails and announcements.
- Kind: there (`complete`), but `ws_change_write_form()` writes the column itself: no required field is checked and nothing is sent. A chain step that completes calls the function.

## Delete?
- `pg_submitted_form_delete()` (`includes/fn/submitted_form_writes.php`), for good. Kind: there; it never sends the e-mail the screen offers by tick.

## A paid form: Mark as paid?
- "Record an offline payment": `pg_order_record_payment()` (`includes/fn/ecommerce.php`, returns bool) on the form's order. Right: the submission's and also a manager's or `manage_ecommerce`.
- Only the screen asks: the form's payment is unpaid (`pg_form_payment_record()`, `includes/fn/form_payments.php`), the order still waits for what the page showed (`pg_order_payment_shown_refusal()`, `includes/fn/order_status.php`), and writes `pg_audit_record()`.
- Way back: `pg_order_payment_undo_refusal()`, then `pg_order_unmark_paid()`, on View Order. No kind: CHN6 brings it for an order, and a form's order is one.

## Its receipt?
- No step of its own: `pg_order_mark_paid()` mails the customer through `pg_order_paid_mail()` (`includes/fn/order_paid_mail.php`), records the form paid and announces `form.paid`. A second mail step would write twice.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-chains-census-customers.md
