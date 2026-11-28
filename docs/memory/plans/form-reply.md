---
name: form-reply
description: Plan (owner 2026-11-28 poll 266, 2026-11-29 poll 270): "Reply" on a form submission e-mails the person who wrote; the reply is a comments row without a page; steps FR1 to FR4
priority: 6
---

## What is asked?
- Owner (2026-11-28): a submission is answered from the panel. Decided: `workflow/decisions-made-product-123.md`. Drawn: `ui/daily-work-drawing.md`, board B job 3, board C. The other jobs: `daily-work.md`.
- Owner (2026-11-29, poll 270): no table for the replies; they go into `comments`, kept apart by rules (`workflow/decisions-made-schema-58.md`). The rules and every reader of `comments` sorted: `form-reply-rules.md`.

## What is there today? (read 2026-11-28)
- `edit_submitted_form.php` has the cards Summary, Form Editor and Details: no reply, no link to the site. `get_submitter_email_address()` (`includes/fn/mail.php`) finds the address: the form's e-mail contact field, else the submitter's account, else a single e-mail field.
- A design template's contact form confirms on a record page with comments on, seen by the submitter alone: the conversation. Whoever may edit the custom form may open it too (`pg_sw_submitted_form_visible()`); `pg_sw_record_url()` builds its address. `add_comment.php` mails the submitter.
- `view_submitted_forms.php` filters through `pg_submitted_form_list_filter()` (`includes/fn/submitted_form_list.php`); unread is its own state (`includes/fn/form_unread.php`). The dashboard's "Reply" row: `queue.php`.

## Where is a reply kept?
- A `comments` row in the submission's thread with no page: `page_id` 0, `item_type` `submitted_form`, `item_id` the submission, `published` 1, `created_user_id` the person who answers, `message` the text as typed.
- No table, column or migration step. The address a reply went to is not kept: the card shows the submission's address.

## What must it never do?
- Show a reply anywhere but the panel's submission screens and the e-mail: not on the site, not in Comments, not through the API.
- Write a reply the mailer refused: the text stays in the box with the error.
- Change the conversation on the site, a form's e-mails, a comment counter, or what unread means.

## How is each screen put together?
- Edit Submitted Form gains the card "Reply" after Summary: the line "To" with the address, the box "Message", the quiet "Send reply"; under it the sent replies, newest first (who, when, the text escaped). Save stays the screen's filled button.
- Without an address the card says "This submission has no e-mail address." and has no box. With a conversation it says so and offers "Open conversation" (the site's record page, a new tab) instead of the box.
- All Submitted Forms: the pill "Answered" beside a row's state; the filter "Not answered".

## Which steps? (tests red first)
- FR1 (M) the rules, before any reply is written: `includes/fn/form_reply.php` (the mark, the write, the read, one SQL condition for "answered": a published comment in the submission's thread, on any page or none, written by another than the submitter); the readers that must leave replies out; the guard test. All in `form-reply-rules.md`.
- FR2 (M) after FR1: the card. The e-mail is plain text, sent at once: subject "Re:" and the form's name, From the site's address, Reply-To the person who answers. The row is written once the mailer took it.
- FR3 (M) after FR1 and after `daily-work.md` DW2 (both change `includes/dashboard/v2/cards/queue.php`): the pill and the filter; the dashboard row counts and opens the same set, the last 24 hours' submissions not answered.
- FR4 (S) close-out: the rules to a file in `data/` that `data/comments-table.md` names, the screens to `ui/`, `ui/daily-work-drawing.md` corrected, this file and `form-reply-rules.md` deleted.

## What is not covered?
- Replies through the external API, attachments, a reply by SMS, templates of answers.

Related: docs/memory/plans/form-reply-rules.md, docs/memory/plans/daily-work.md, docs/memory/ui/daily-work-drawing.md, docs/memory/data/comments-table.md, docs/memory/data/submitted-form-delete-thread.md
