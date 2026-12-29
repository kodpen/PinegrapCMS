---
name: panel-write-sent-again
description: A Workspace write whose answer was lost is sent again as the same write (send_key, includes/panel/sent_once.php): one message, task, note or file; which actions, where the answer is kept, how long
---

## What happens when an answer is lost after the server did the work?
- The screen sends the write once more by itself after 1.5 s, and again when the person presses again, under the same `send_key`; the server gives the first answer instead of making a second record.
- Before: a message sent again was posted twice, a new note was kept twice, and a note's own lost save came back as "You changed this note meanwhile on another screen or device".

## What does the browser do?
- `assets/js/workspace_send_key.js` (`PGWsSendKey.keeper()`), used by `apiKeyed()` and `apiUpload()` in `workspace.js`. A key lives only while its answer is missing (10 minutes at most): the same words sent on purpose after an answer are a new message. A refusal after a loss keeps it, and so does the code `still_running`.
- A write is the same one when its action and its data are the same; a file, when its name, size, time, place and words are (its place in a group of files may differ).
- `error.lost` marks a request without an answer: a failed line, a body cut off, a gateway's 502 or 504. Its words are `error_no_answer`; the browser's own "Failed to fetch" is never shown.
- The guest page sends its message through the same script (#20440): action `ws_guest_send`, the slot's person is the guest (`ws_guest_handle()`), and the page reads the conversation anew instead of a kept answer.
- The talks with an assistant send through it too: `assistant-line-sent-once.md`.
- A reply and a file of the panel's chat: `ui/chat-window-send-and-unread.md`.
- The quick note in the header keeps a key of its own (`pg_quick_note_init()`).

## What does the server do?
- `pg_panel_sent_once()` (`includes/panel/sent_once.php`), called after the form token's check. The slot is a SHA-256 of the person, the action and the key.
- Only the actions in `pg_panel_sent_once_actions()` (the ones that make a record); the script's `ACTIONS` is the same list but for `design_save` ([[designer-save-lost-answer]]), held together by a test. A new action that makes a record goes into both.
- A note, an item and hours on a task, a channel, an approval and a record made in the Workspace joined in #23198: hours written on a bad line stood twice in the month and on the invoice draft.
- The E-mails screen's sends joined in #23257: `ws_mail_new`, `ws_mail_reply`, `ws_whatsapp_reply`, `ws_sms_reply`, through `workspace_mail.js`.
- Joined later (#23315): `ws_forward`, `ws_contact_followup`, `ws_channel_customer_followup`, `ws_flow_create`, `ws_poll_again`, `ws_template_apply`. "Remind me" of the contacts list has a keeper of its own in `pg_hot_contacts.js`; `includes/fn/contact_list.php` loads `workspace_send_key.js` before it.
- Outside the list on purpose, as each finds its own first record: `ws_task_item_task`, `ws_meeting_note`, `ws_note_from_message`; "Copy last week" of the shifts refuses a second copy.
- The answer lies 15 minutes in `api_idempotency` as `app_id` 0 with `request_hash` 'panel', as a Data table's site add does ([[data-site-add-key]]). `status_code` 0 is a write still running: the second request waits up to 20 s for it, then is refused with `still_running`.
- A refusal or a fatal error keeps nothing, so the write is tried again. A store that fails never refuses a write.

## Where is it tested?
- `tests/panel_sent_once_test.php`.

Related: docs/memory/workspace/data-site-add-key.md, docs/memory/ui/panel-slow-connection-hunt.md
