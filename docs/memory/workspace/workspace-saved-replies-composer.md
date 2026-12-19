---
name: workspace-saved-replies-composer
description: Saved replies in the panel (#3114): the composer's ; list (at(), match()), {customer}/{order} filled by the server, insertStored() as one undo step, the Insert menu drawer that manages them
---

## How are they put into a message?
- `;` and up to 32 letters, digits (any script, `\p{L}\p{N}` as the server keeps them), `-`, `_` at a line's start, after a space or a chip (`at()` in `assets/js/workspace_replies.js`, bundled in workspace.min.js) opens the list in the channel and thread composer (`self.savedReplies`), never in code, a link, a cell or a card, nor while a word is composed.
- `match()`: shortcuts starting with the word first, then titles holding it (Turkish lower case), at most 8. Escape leaves that `;` (`replySkip`). Nothing matching: no list.
- The list is read on the first `;` (`ws_saved_replies` action with `channel_id`) and kept 60 s per channel; a save or delete forgets it.
- The server fills the body for the channel (`ws_saved_replies_for_box()`): `ws_saved_reply_fill()` swaps `{customer}`/`{order}` in any case; `ws_saved_reply_values()` reads `ws_customer_identity()` + `ws_customer_summary()` as the reader sees them: the name only when the record is known to them, the latest order number only with the ecommerce right. A placeholder without a value stays as typed, so the writer sees it. `labels` carries the names of the body's tags.
- In a discussion the customer is the channel's it is about (`ws_saved_reply_place()`): a thread row carries no customer, so until the saved-replies bug hunt a discussion left `{customer}`/`{order}` unfilled.
- The pick goes through `PGWsEditor.insertStored()`: the `;word` deleted and the blocks placed in one `change()`, so one Ctrl+Z brings `;word` back; tags become chips.

## And in the e-mail reply box?
- The "Reply by e-mail" drawer (its writing box, or a textarea where the box is missing) and the WhatsApp/SMS answer open the same list (#8402): `at()`, `match()`, `meta()` (a team reply marked) and `cached()` of `PGWsReplies`; only with `saved_replies` on. Arrows, Enter/Tab picks, Escape leaves that `;`.
- There `{customer}`/`{order}` are filled for the conversation's own sender (`ws_saved_replies` with `conversation_id`, `ws_saved_reply_conversation_place()`): its verified contact, else its account; a sender matched to no record leaves them as typed. The writing box names its conversation by `data-ws-reply-conversation`, read by `PGWsReplies.conversationOf()`. Until the saved-replies hunt of 2026-12-19 they came from the box's channel, whose customer is somebody else.
- The pick is plain text (`PGWsMail.plain()`: tags by their names, lines kept) in place of `;word`, through `insertText` so Ctrl+Z undoes it. The list opens under the box (`.ws-mail-reply-box .ws-picker`). Tests: `tests/workspace_mail_saved_replies_test.php`.

## Where are they managed?
- The composer's Insert (+) menu, "Saved replies": a drawer with two parts, the person's replies and the Team's (#8405), each listed to put into the message, edit, delete with a confirmation, and a form (shortcut, title, text in a rich field with `@`/`#`). The Team part has no add, edit or delete without the right (`manage_team` of the `ws_saved_replies` answer); the server refuses anyway. In the `;` list a team reply's row reads `;shortcut · Team` (`PGWsReplies.meta()`, the one line in workspace.js that draws it). Panel actions `ws_saved_reply_save` / `ws_saved_reply_delete` go through the same `ws_saved_reply_save()` checks as the API; `ws_saved_reply_error_text()` is the refusal text both use.
- Tests: `tests/workspace_saved_replies_picker_test.php` (Node: `at()`, `match()`, `preview()`, and the wiring). The list, keys and drawer in a browser were not run (Working mode 4).

