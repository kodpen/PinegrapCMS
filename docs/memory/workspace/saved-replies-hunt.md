---
name: saved-replies-hunt
description: Second bug hunt of Workspace saved replies (2026-12-19): the e-mail/WhatsApp/SMS answer filled {customer}/{order} from the box's channel; fixed; what read clean and what was left
---

## What did the hunt find and fix?
- An answer to an e-mail, WhatsApp or SMS conversation filled `{customer}` and `{order}` of a saved reply from the box's channel (`ws_saved_replies` with `channel_id`). A box's channel holds many customers' conversations: the placeholders stayed unfilled, or took the channel's own customer, a different person, into a mail to the sender.
- Now the answer's `;` list asks with `conversation_id`; the server reads the conversation for a reader who may answer it (`ws_saved_reply_conversation_channel()`, `ws_mail_can_answer()`) and fills for its verified contact, else its account (`ws_saved_reply_conversation_place()`, pure). A sender matched to no record leaves both as typed, as for a channel about nobody.
- Tests: `test_ws_saved_reply_conversation_place`, `test_ws_saved_replies_picker_cached_conversation`, the mail wiring test.

## Why is the conversation read from a data attribute?
- The rich writing box's `;` list is run by the composer code in `workspace.js`, which hands `PGWsReplies.cached()` only a channel id. `cached()` reads the conversation from `data-ws-reply-conversation` around the focused box, so the channel composer is untouched; the textareas pass it directly.

## What read clean?
- The checks of `saved_replies.php` and the API routes, as the first hunt (#16285) found them; the drawer's buttons by `manage_team`.

## What was left?
- A shortcut differing only by accents (`sablon` beside `şablon`) passes the API's `dry_run` while the real write is refused 409 `shortcut_taken` by the `utf8mb4_unicode_ci` unique key; any other failed INSERT/UPDATE also answers `shortcut_taken`.
- The API's delete answers `deleted: true` without reading the DELETE's result.
