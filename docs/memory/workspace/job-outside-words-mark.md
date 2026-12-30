---
name: job-outside-words-mark
description: The mark of an assistant's job that knows words from outside the team (outside_words.php): what sets it, what counts as inside, who asks it; such a job never publishes by itself
---

## What is the mark?
- `outside_words` in a job's `config` (`ws_assist_jobs`), so every later request of the job sees it. Set by `ws_outside_words_mark()`, asked by `ws_outside_words_read()`, both in `includes/workspace/outside_words.php`.
- It is not one of `ws_ai_own_marks()`: those keep an answer in the person's own talk, words from outside do not.

## When does a job have it?
- Its run was started by them: any start but by hand, a schedule or an event of an inside kind of record; a run about a record that is not inside.
- Its list goes through records that are not inside, or its instruction is filled from a box that is not inside.
- Its instruction reads a text variable of the flow (`{{var.<name>}}`), whoever wrote it last and whenever: a variable is not placed inside. A number variable carries no words and does not count. Nothing about who wrote it is asked or stored.
- It calls a tool that reads them: a form record, a comment, an order, a mail, a message, a file of a message, an outside source. Set before the read, so a refused read sets it too; only a read by a number no record has leaves it off (`job-outside-words-missing-record.md`).
- The try before it in the same run had it.
- It is given a memory record an application wrote: `assistant-memory-outside.md`.
- It is given a working note of its box that no job vouches for (`ws_assist_notes_inside()`): written by a job with the mark, by one that is gone, or by hand on the Memory tab. A job without the mark, and a person who adds a rule, vouch for the note as it is written (`notes_inside` of the job's `config`).
- Without being set: an outside assistant's job (Claude, an app agent, an MCP server) and one with web search, as what they read is not seen here.

## What counts as inside?
- What `ws_outside_words_inside()` names: kinds of record, starts, boxes, tools, kinds of the reading tools. Anything not listed is outside, a new tool or kind too, until it is placed there and in `tests/workspace_outside_words_test.php`.
- For the Site keeper alone also its own draft (`site-keeper-own-draft.md`) and a post only staff or it wrote (`site-keeper-site-text.md`, `site-keeper-reads-posts.md`).
- `read_watch` is inside as counts, outside with an id (`watch-reads.md`).
- Architect (2026-12-30): a form record's text is words from outside, whichever tool gives it. An answer of the translation store is judged by whose texts it carries, before the job has it; one that cannot be told is outside. A job that reads the team's own texts alone stays without the mark.
- `ws_outside_words_given()` asks that wherever the answer is at hand (`ws_outside_words_tool()` knows the call alone); a new owner type of the store is outside until `ws_outside_words_team_texts()` names it (`tests/workspace_outside_words_translations_test.php`).
- A picture a form record holds (`form_data.file_id`) has that record's texts: `pg_tr_context()` says it in `where.from_record`. Null counts as outside: the read failed, or the text's use in a record may not be told to the reader and its owner comes after `form_records` in the order. A picture of the site is the team's.

## Who asks it?
- `ws_assist_gate()` for `page_publish` alone: with it the publication is a card, whatever "May publish" says. The page is still made as a draft.
- `ws_content_rules_stamp()` for what people outside the team read (`job-outside-words-kinds.md`): it waits unless the box's switch allows it (`job-outside-words-switch.md`). Other changes go as the box allows.
- The journal: "Not applied at once, left as a proposal · … · it read words from outside, so a person publishes it" (`ws_assist_pn_held_why()`).
- The Site keeper is to use the same mark (`plans/site-keeper-permission.md`).

Related: docs/memory/workspace/workspace-flows-assist-page-new.md, docs/memory/workspace/workspace-outside-caution.md
