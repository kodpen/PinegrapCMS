---
name: message-file-gone
description: A Workspace message whose file was deleted for good keeps the file's name with "This file was deleted."; the payload key file_gone, what reads it, a group with gone files, the preview's answer
---

## What does a message show once its file is deleted for good?
- The file's own name (`ws_messages.file_name`) and "This file was deleted.", with no Preview, Download, Open, Share by link or Edit. Before, the message stood with only its sender and the time (issue #18951).
- A caption, reactions and answers stay as they were.

## Which payload key says it?
- `file_gone` (`ws_message_payload()`): `name` only, when `file_id` is above 0 and its `files` row is gone; null else. `file` stays null then, so whatever reads `message.file` never takes a gone file for a present one.
- A deleted message, one the reader deleted for themselves, and a message that gave up its file (`file_id` 0) carry null: no name is told.

## How is it drawn in a channel and a discussion?
- `goneFileCard()` (`workspace.js`): the shell of the file card (`.ws-file-card`) with `bi-file-earmark-x`, the name and the line, nothing to press; a recording reads "Voice message". The message's menu has no "Open file", "Open the text" or share items: they ask for `message.file`.
- A group: `goneFileMessages(head, messages)` gives the head and members whose file is gone, drawn under the files left; `groupFiles()` holds only files that are there, so its count and "Delete this message and its N files?" leave them out.
- A reply's quote, the start of a discussion's message, the forward window and a `#` message's popup name the file (`messageFileName()`); Copy of chosen messages writes "File: name (This file was deleted.)". An application's line with a gone file does not fold (`appLine()`).

## What does the preview answer?
- `ws_file_office`: "The file could not be found." for a message whose file is gone; "There is no preview for this kind of file." for a kind it cannot show and for a message without a file.

## What do a guest and an exported channel show?
- The guest page: `file_gone` with `name` and `text` (the line, translated by the server), only where `ws_guest_file_reached()` lets the guest open the file; drawn by `drawGoneFile()` (`workspace_guest.js`), a group's under its head.
- An agent's gone `.html` is not named to a guest: it may have been a live page the guest was not shown, and its versions, which told a page from a file, went with it.
- An exported channel (Markdown and print) writes "name — This file was deleted." without a link; its Files list leaves it out.

## What does a talk with an assistant show?
- `ws_talk_file_gone()` (`assistant_talk_view.php`): "name — This file was deleted." under the line's words, in the talk, a past conversation and its note. Before, a line that was a file alone was left out, though the list counted it.

## What of a file in the Recycle Bin?
- Its `files` row is still there: the message shows it as before, with Preview and Download, until it is deleted for good.

## Where is a gone file not told?
- The channel's Files tab lists only files that are there, though the count on the tab counts messages with a `file_id`.
- The Site API's and the MCP server's message object answers `file: null` and has no key for it.

## Tests
- `tests/workspace_message_file_gone_test.php` (the payload, the preview's order, the group, the card without buttons, the export, the guest page).

Related: docs/memory/workspace/workspace-file-card-preview.md, docs/memory/workspace/workspace-file-groups.md
