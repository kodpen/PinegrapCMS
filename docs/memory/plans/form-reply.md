---
name: form-reply
description: Plan (owner 2026-11-28, poll 266; table asked with poll 270): "Reply" on a form submission e-mails the person who wrote and stays under it, "Answered" in the list; steps FR1 to FR4
priority: 6
---

## What is asked?
- Owner (2026-11-28): a submission is answered from the panel. Decided: `workflow/decisions-made-product-123.md` (poll 266). Drawn: `ui/daily-work-drawing.md`, board B job 3 and board C. The other four jobs: `daily-work.md`.

## What is there today? (read 2026-11-28)
- `edit_submitted_form.php` has the cards Summary, Form Editor and Details: no reply, no link to the site. `get_submitter_email_address()` (`includes/fn/mail.php`) finds the address: the form's e-mail contact field, else the submitter's account, else a single e-mail field.
- A design template's contact form confirms on a record page with comments on, seen by the submitter alone: the conversation. Whoever may edit the custom form may open it too (`pg_sw_submitted_form_visible()`); `pg_sw_record_url()` builds its address. Its comments are `comments` rows with `item_type` `submitted_form`; `add_comment.php` mails the submitter.
- `view_submitted_forms.php` filters through `pg_submitted_form_list_filter()` (`includes/fn/submitted_form_list.php`); unread is its own state (`includes/fn/form_unread.php`). The dashboard's "Reply" row: `includes/dashboard/v2/cards/queue.php`.

## Where is a reply kept?
- In a table of its own, `form_reply`: `id`, `form_id`, `user_id`, `email_address`, `message` (plain text), `created_timestamp`; key (`form_id`, `id`). Asked of the owner with poll 270; FR1 does not start before his answer.
- Not in `comments`: more than a hundred queries read it (the moderation queue, the dashboard's counts, the API, the site's recent comments, the privacy export), and a private reply must appear in none.

## What must it never do?
- Show a reply anywhere but the panel's submission screens and the e-mail; add another table or column.
- Write a reply the mailer refused: the text stays in the box with the error.
- Change the conversation on the site, a form's e-mails, or what unread means.

## How is each screen put together?
- Edit Submitted Form gains the card "Reply" after Summary: the line "To" with the address, the box "Message", the quiet "Send reply"; under it the sent replies, newest first (who, when, the text). Save stays the screen's filled button.
- Without an address the card says "This submission has no e-mail address." and has no box. With a conversation it says so and offers "Open conversation" (the site's record page, a new tab) instead of the box.
- All Submitted Forms: the pill "Answered" beside a row's state; the filter "Not answered".

## Which steps? (tests red first)
- FR1 (S) the table by a migration step of the open version, rerun twice; `includes/fn/form_reply.php` with the rows' read and write and one SQL condition for "answered": a `form_reply` row, or a published comment in the submission's thread written by another than the submitter. `pg_submitted_form_delete()` removes the rows; the privacy export carries them.
- FR2 (M) after FR1: the card. The e-mail is plain text, sent at once: subject "Re:" and the form's name, From the site's address, Reply-To the person who answers. The row is written once the mailer took it.
- FR3 (M) after FR1 and after `daily-work.md` DW2 (both change `queue.php`): the pill and the filter; the dashboard row counts and opens the same set, the last 24 hours' submissions not answered.
- FR4 (S) close-out: `data/` gets the table's file, `ui/` the screens' file, `ui/daily-work-drawing.md` corrected, this file deleted.

## What is not covered?
- Replies through the external API, attachments, a reply by SMS, templates of answers.

Related: docs/memory/plans/daily-work.md, docs/memory/ui/daily-work-drawing.md, docs/memory/data/comments-table.md, docs/memory/data/submitted-form-delete-thread.md
