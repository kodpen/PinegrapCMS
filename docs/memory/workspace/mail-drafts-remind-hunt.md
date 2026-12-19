---
name: mail-drafts-remind-hunt
description: Bug hunt of the Workspace e-mail drafts and Remind me later (2026-12-19): the draft sent twice, "Last e-mail" moved by a draft; what read clean and what was left
---

## What was fixed?
- A draft sent twice: two people had the same reply draft open (a reply's draft is read by the whole channel), both pressed Send, and the customer got the answer twice; so did one person with the draft open in two tabs.
- Cause: the panel's Send never asked whether the draft was still there. Now Reply by e-mail and New e-mail refuse a form whose `draft_id` names no draft any more: "This draft was already sent or deleted."
- Where: `ws_mail_draft_sent_gone()` / `ws_mail_draft_send_stale()` in `mail_drafts_screen.php`, called in `actions.php` before `ws_mail_send()`. The API's send already answered 404 for a gone draft.
- "Last e-mail …" on a mailbox's card in Workspace settings moved whenever a draft of the box was saved (a draft's `created_at` moves on every change). `ws_mail_settings_boxes()` now leaves drafts out (`ws_mail_drafts_excluded_sql('i')`).
- Tests: `tests/workspace_mail_drafts_screen_test.php` (`test_workspace_mail_drafts_screen_send_stale`), `tests/workspace_mail_drafts_test.php` (the readers list).

## What read clean?
- The readers that leave drafts out (`mail-drafts.md`), and also: the AI's conversation (`mail_ai.php`), the support request page (`support_requests.php`, sent states only), the privacy export, the unread condition (incoming only), the list's snippet, the Sent and Not sent views (send states named), the Sent folder reader (never through `ws_mail_ingest()`, so it wakes no reminder).
- A draft is deleted only after its mail is stored, a reply's only with an answer in its own conversation; Undo send turns the mail itself back into a draft, which the reopened form sends by its own id.
- Remind me later's times: "Tomorrow morning" is the next calendar day at 09:00 in the person's zone (`modify('+1 day')` then `setTime()`, so a clock change keeps 09:00); "Next week" on a Sunday is the next day, Monday; a chosen time follows Send later's limits.
- A reminder comes back only to its own person (`ws_notify()` of the row's `user_id`), after a claim on `woken_at`, and is dropped silently when the person can no longer read the channel or the conversation is gone (its channel is then not found). A deleted conversation (first mail undone) leaves nothing that is ever told.
- The set-aside condition is in the list and the unread count but not in a search; Mark all as read and opening the conversation end a woken reminder.

## What was left?
- The Drafts view shows Open draft and Delete on a reply draft of a channel the person reads but may not answer in; both then answer "This draft cannot be …". Hiding them is a screen change (needs its screen check).
- A new-mail draft of a removed mailbox stays in Drafts with an empty mailbox name; Send then refuses the box.
