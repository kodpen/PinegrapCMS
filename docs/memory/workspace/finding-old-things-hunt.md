---
name: finding-old-things-hunt
description: Bug hunt of finding something two years old in the Workspace (PR #19100): search, old messages, files, notes, old links, volume; what was fixed, read clean and left
---

## Which situation was played?
- On a sandbox: two years, 50,000 messages in eight channels (two archived, one private to one person), 5,000 files, 3,000 tasks (2,700 finished), 500 notes, 1,000 decisions, a colleague whose account is disabled, a file in the Recycle Bin, one deleted for good, a cleared conversation.
- The single screens have hunts of their own: `workspace-search-hunt.md`, `channel-year-old-hunt.md`, `channel-pin-archive-hunt.md`, `timeline-hunt.md`.

## What was fixed?
- The search box (Ctrl+K) showed the newest eight of a thousand and wrote "8". A group with more says "8+" and ends with "Show more": 50 further lines of that group alone, up to 500 (`WS_PALETTE_MOST`, `ws_palette_group()`), then it asks for one more word.
- Messages were the newest 50 hits less the decisions among them, so new decisions hid every message; they are now read without the decisions.
- The Tasks group reads on past the tasks the person may not see.
- Words that stand together on the screen were not found when the text holds a line end, two blanks or a bold mark between them: `ws_palette_text_columns()`, used by the search box, My Notes and the Decisions screen.
- An archived channel was not found by its name: it stands after the open ones, "Archived channel" under it.
- A task was not found by its number: `ws_task_number_asked()` reads T-41, G-41 and A-41 (the letters the shipped languages write) in the search box.
- A link to a message that is gone opened the conversation without a word: `messageGone()` (workspace.js) says so and stands where the message was.
- The Person filter of the Decisions screen held today's team only: who decided something and has left stands under "No longer in the team" (`ws_timeline_left_people()`, of the channels the reader may read).
- Tests: `tests/workspace_find_old_test.php`.

## What read clean?
- Time in the database at this volume: a search of one word 50 to 160 ms, of several words up to 330 ms (the text is read twice, no index serves `LIKE '%…%'`); My Notes with 500 notes 70 ms, a page of files 65 ms, decisions 31 ms, a year's export 210 ms.
- Access: a private channel the reader is not in gives no hit, no name and no count.
- Turkish letters in both cases, `%` and `_`, an accent written as two signs, a link's words and its address, a message in an archived channel, a date with its year.
- A jump to a message two years back and reading on both ways; a link after the channel was archived; a channel, task or note that is not there says so.
- The export by dates; My highlights and its pages; a note's versions (the newest 30, by decision); a disabled writer keeps the name, a deleted one reads "Former member".
- A found file that is in the Recycle Bin opens; one deleted for good opens its message.

## What was left?
- The words are looked for as one phrase in the order typed; a mentioned person's name, "12500" for "12.500", a writer and dates are not searched: #19227.
- My Tasks searches the open tasks unless Filter says otherwise and does not name the finished ones, nor finds a number: #19228.
- The export of a cleared channel says "All messages" and leaves the earlier versions' messages out: #19229.
- The `ws_search` action (the # message picker, `ws_message_search()`) still misses words over a line end: #19230.
- Panel records keep 20 lines at most (`ws_ref_search()`), without a word about more.

Related: docs/memory/workspace/workspace-search-hunt.md, docs/memory/ui/search-window.md
