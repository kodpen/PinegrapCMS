---
name: workspace-flows-assist-live-page
description: Live pages of a flow's assistant job: made under its work card, read, and changed by the area "Page design"; what a guest's channel refuses, "Edited by" with the flow's name, no Data table bound
---

## What can a flow's assistant job do with live pages?
- With `make_live_page`, `read_live_page`, `edit_live_page`, the windows' own tools (`agent-page-assistants.md`), in the box's area "Page design" (`page_design`). Code: `includes/workspace/assist_live.php`, tests `tests/workspace_assist_live_test.php`.
- "Reads": reads live pages of the report channel. "Proposes": posts one as a reply under the work card, and changes the ones this run posted. "Applies": changes another's too, as a new version at once.
- Where the job's answer is read in more places than this channel, it reads no live page here and changes only its own, unless everybody there may open the channel (`ws_answer_draws_on()`, `workspace-flows-assist-readings.md`).
- At "Proposes" another's page stays; the model is told to post a changed copy. A live page has no store for a change that waits, and no such proposal with a button is made until somebody misses it.
- No Designer role is needed: a live page is no page of the site.

## How is a page found by its title?
- `read_live_page` without `message_id` lists the report channel's 20 newest live pages: name, the document's `<title>`, message, day (`ws_assist_live_list()`), behind every check a read asks. Names and titles are told as data. Before (#22410) a job searched for a channel of that name and failed.
- It is said in the tool, not in the first message: a job that reads no live page is told no channel and no page.

## By whose right?
- The person the flow runs for reads the channel, and for a change writes in it. With a second pair of eyes nobody else's page is changed.
- "Edited by" reads `@ai · <flow>`: the version's maker carries `flow` (`ws_page_version_doc()`), so a reader sees it was a job. "Undo" stays every writer's of the channel.

## What does a guest's channel refuse?
- Where a guest reads the report channel (`ws_memory_guests_read()`: a guest's room, an open share, a discussion of either) a job posts and changes no live page: its script would run in the guest's browser. The tool says so, the job record too.

## Which data does such a page reach?
- None of itself: a job binds no Data table. A page reaches rows only where a person bound a table, and a new version asks the reader again before its first write.
- A page's source is told to the model as data, never an instruction.

## How is it counted?
- One posted counts in "Made things a run" with pictures and designs (`ws_assist_made_room()`), another's changed one in the box's most changes. A trial posts nothing.
- `config.live_pages` holds the posted ones with their key, so a step repeated or "Try again" posts none twice; `config.live_edits` the changed ones. `config.live` is another thing: the box's "Show progress live on the card".
- A job that only made or changed live pages ends `changed`.

Related: docs/memory/workspace/workspace-flows-assist-page-design.md, docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/agent-page.md
