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
