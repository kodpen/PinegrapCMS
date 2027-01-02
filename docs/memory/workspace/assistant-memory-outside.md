---
name: assistant-memory-outside
description: Words from outside the team and an assistant's memory: when a request counts as knowing them, why each of the three memories then asks, and which flow jobs count as knowing them
---

## What did this close?
- A mail read in a channel, then "remember this": the mail's words went into the channel's memory at once, a flow job was given them as the team's own, and with "May publish" its page went on the site with nobody having seen them.

## When does a request know words from outside?
- `ws_memory_record_outside()`: it read them (`outside_words_read` in its work file), one of the last 40 answered requests of the channel or task did, its channel, the channel a discussion hangs on or its task's holds a guest's line, an e-mail or a forwarded copy of one, or the assistant is not Pinegrap AI or a model assistant, whose reading the site does not see.
- `ws_memory_outside_seen()` sets the mark after each tool call in `ws_ai_step()`: a tool that reads, by the list of the jobs (`ws_outside_words_tool()`); `read_channel`, `read_task` and `search_messages` by an author named "outside the team" in the answer.
- Not seen: words in a picture or a file the person sends with their own line.

## Which memories ask then, and who sees the text?
- All three, a channel's, the general and the person's own (architect, 2027-01-02): only what the person said is written at once, asked for or not. Whoever presses Add on the card sees the rest.
- Without a channel (a note, a task of no channel) the requests beside it are the person's own of that note or task; where there is none, the request's own mark alone. `channel_id IN (0)` would read everybody's.

## Which jobs count as knowing them by what they are given?
- A record last written by an application (`updated_by_kind` app: the memory permission of the Site API), as nobody pressed for it (`ws_assist_memory_outside()`). With the General choice one such record in the general or the report channel's memory is enough, as the job lists and opens them all.
- A working note nobody vouches for: `job-outside-words-mark.md`.
- `read_module` of kind `memory`: always, as it opens records of other channels.

Tests: `tests/assistant_memory_write_test.php`, `tests/assistant_memory_job_test.php`.

Related: assistant-memory-writes.md, job-outside-words-mark.md, workspace-flows-assist-notes.md
