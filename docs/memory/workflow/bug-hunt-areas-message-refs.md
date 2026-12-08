---
name: bug-hunt-areas-message-refs
description: Bug hunt of the message tag <#message:N> (2026-12-08): four faults fixed (place, e-mail sender, private words in kept titles), two left as issues
---

## What was read?
- `includes/workspace/message_refs.php` whole; its use in `refs.php` (`ws_refs_resolve()`), `render.php` (`ws_plain_text()`), the popup action, the paste in `workspace_editor.js` (`pastedMessageRef()`), the card in `workspace.js` (read only, held by open PRs) and the callers of `ws_plain_text()` that keep or send a text.
- Read clean: the right per reader (shown, hidden, gone, deleted for the reader), nested tags, the popup behind the right, the paste of a tag or a Copy link address, agents' briefs (the asker's right is meant: `message-reference.md`).

## What was fixed?
- A message of a direct message read "Ayşe · # · 10:00" and "Ayşe in #": a direct channel has no name. `ws_message_ref_place()` names the place as the inbox does: `#name`, a discussion by its channel, "Direct message", a mailbox's name. The ref's `message.place` carries it.
- An e-mail's message read "E-mail" as its sender: the writer is now read with `ws_message_rows_senders()` / `ws_message_row_sender()`, as the pinned bar names it.
- A discussion's title (`ws_thread_start()`) and a task made of a reply (`commands.php`) kept the referenced message's sender, channel and words as their writer could read them, shown to readers without that right. `ws_message_refs_as_numbers()` turns each tag into "Message #N" before such a text is kept.

## What was left, and why?
- #14405: the `workspace.message.created` webhook's `text` (`messages.php`, read only for the hunt) carries a referenced private message's words.
- #14406: the card's meta line writes `'#' + message.channel` (`workspace.js`, held by open PRs); it should use `message.place`.

## Which tests?
- `tests/workspace_message_ref_test.php`: place of each channel kind, the mail sender, numbers for kept texts.
