---
name: bug-hunt-areas-saved-replies
description: Bug hunt of Workspace saved replies (store, API, the ; list in the composer and mail box, the drawer), 2026-12-08: two faults fixed, what read clean, what was left
---

## What was looked at?
- `includes/workspace/saved_replies.php` whole (shortcut, input, rows and save checks, save, delete, fill, values, the box list), `api_saved_replies.php` (routes, refusals, 404 for another's reply, dry runs, team right before the rehearsal).
- The panel actions `ws_saved_replies` / `ws_saved_reply_save` / `ws_saved_reply_delete`, `assets/js/workspace_replies.js` (at(), match(), cached(), the drawer), the composer's `;` wiring in workspace.js, and the mail box's list in workspace_mail.js.
- Tests: `tests/workspace_saved_replies_test.php`, `workspace_saved_replies_picker_test.php`, `workspace_mail_saved_replies_test.php`.

## What was fixed?
- The `;` list never opened for a shortcut with a letter outside Latin and Turkish (`;café`, `;größe`, Cyrillic), though `ws_saved_reply_shortcut()` keeps any `\p{L}\p{N}`. `at()` now reads `[\p{L}\p{N}_-]{0,32}` with the `u` flag, as the writing box's own inline rule does.
- The e-mail reply box's `;` list drew only `;shortcut`, so a personal and a team reply sharing a shortcut were two identical rows; it now draws `PGWsReplies.meta()` (`;shortcut · Team`), as the composer.

## What read clean?
- Every read and write names `user_id` and `scope`; another person's reply is 404 in the API and "could not be found" in the panel; team writes and deletes are refused without the right in the store itself; the unique key's refusal answers `shortcut_taken`; `{order}` leaves incomplete orders out (`ws_customer_order_where()`); the drawer's texts are all in the `#ws-config` block.

## What was left, and why?
- In a discussion (a `thread` channel) `{customer}` and `{order}` stay unfilled: the discussion's row has no customer, only its parent channel has. Filling from the parent changes what a discussion shows of a customer, a product question, so left.
- A failed read of the list is kept as an empty list for 60 s (`cached()`), so the `;` list stays closed for a minute after a network error. Rare, left.
- A body at the message limit can pass it once `{customer}` is filled; the send then refuses it with its own message. Left.
