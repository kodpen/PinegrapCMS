---
name: assistant-side-read-notes
description: How a side read's notes reach the answer: the conversation begins again after each part, yes or no on each note, the site counts, the reader's remarks on its own reading stay behind
---

## What does the reader see after its notes?
- The conversation begins again (`ws_side_read_begun()`): the question, what the site has kept (lists gone through, count, notes), then the next rows or the end of the list. No `note_found` call stands there without its rows. Records read one by one are put away the same way.
- Two texts that asked the reader to trust its notes did not help: it saw its calls without rows, took them for made up and wrote so, and in 4 of 6 tries the assistant dropped right notes (#21921, #22284). Do not add a third.

## Who counts "how many"?
- The site (`ws_side_read_counted()`): each note carries `yes` (one of those the question asks for) or no. The number of notes is not the number asked for: 101 notes were told as 101 products, 8 of them being the opposite.
- `rest` of `note_found` says what every row not noted is. For "which never mention it" the reader notes the few exceptions, and the site counts and lists the others.
- Rows looked at and not noted are counted and named to the request, 1,500 characters at most: without that "87 were never read" was told of rows that had been.
- A later pass's yes or no replaces the earlier one; the note stands behind the earlier note.

## And a record opened whole after its row was noted?
- The next call has `note_found` alone, and the new note takes the place of the earlier one ("to be read whole"); then the conversation begins again without the full texts. No record of a list is opened when fewer than two calls are left, one to note it and one to sum up.

## What reaches the request?
- The site's counts, then the notes, those with yes first, then the reader's words. It is told to answer from the list and not from what the reader says of its own reading, and to give all those with yes, none left out by a rule of its own (it had said that no district is used abroad).
- `remarks` stay with the reader once every row was looked at. Where a part is missing they go along. Findings the reader wrote as plain words instead of calling the tool (`words`) always do.

Related: docs/memory/workspace/assistant-side-read-lists.md, docs/memory/workspace/assistant-side-read-second-pass.md
