---
name: site-keeper-reads
description: What a run of the Site keeper is given and may read (site_keeper_context.php): its first message, what changed as counts, short lists, who reads for it (ws_ai_asker_owner())
---

## What does a run start with?
- Its duty's text, today's date, the record whose event woke it, where the run before stood if it was cut (a record's number, never its title), what changed since the duty last looked, and what the site holds it to. Nothing else: no memory entry, no other duty, no earlier run's words (`read_module` kind `decisions` is refused too).
- Places for the note of a single wake, the duty's notebook page and the common page: `ws_keeper_wake_given()`. The two pages come from the notebook (`site-keeper-notebook.md`), with a sentence on how full the duty's page is, the note from the wake (`site-keeper-single-wakes.md`). Each is cut at the page size, is data, and "proves nothing".

## How is "changed since the last run" counted?
- `ws_keeper_news()`: for each kind the duty reads (orders, form records, comments, products, pages, contacts; `ws_keeper_news_kinds()`) a count and the newest 20 numbers. A new kind is a row there.
- Since the start of the duty's last run that came to its own end. A failed or cut one has not seen everything, and one started by an event or a single wake (`start_key` `event:` or `wake:`) looked at one matter, so the count goes back to the run before it. Where a duty is woken by events alone an event's run does move it. A wake that made no job moves nothing.
- Of several events while a run works only the first starts the next run, so that run is told the counts too: the others stand in them.

## How does it read?
- `ws_keeper_tool_run()` wraps every tool of a keeper's run, from `ws_ai_tool_run()`: a list has 20 rows at most and its total, a search leaves out what its first records hold, a record is opened with `read_record` or by its id. A comment counts as opened in its list, as no tool opens it alone.
- What it opened and how many calls it made stand in the job's `config`, key `keeper` (`ws_keeper_run_kept()`): kept by the site, read anew each time.
- The Site API's readers behind `read_site`, `read_module` and `read_report` ask who reads with `ws_ai_asker_owner()`: `api_load_owner()` finds no account for the keeper and answered "no longer an active user". It answers for the keeper only while a tool of its run runs, and null while it is paused; what a duty may read of it is the gate's to say, asked before. No application, key or device can be the keeper's, as those ask `api_load_owner()` itself.
- A duty that only watches reads no kind of record: its job gets no `search_records`, `read_record` or `ask_question` (`ws_assist_tools()`; an empty `enum` is a schema a provider may refuse), and the prompt names the kinds the job may read (`ws_assist_job_readable()`), not all of the keeper's (PR 22711).

## What is open?
- A duty finds orders, bookings and accounting records by search (10 at a time, no next page) and by the numbers of what changed: their paged lists are in no area, so the gate leaves them closed. Going through all open orders waits for a list opened under its own name.

Tests: `tests/site_keeper_context_test.php`.
Related: docs/memory/workspace/site-keeper-ceilings.md, docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/workspace-flows-assist-jobs.md
