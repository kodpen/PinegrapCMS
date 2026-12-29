---
name: site-keeper-second-door
description: A yes of the Site keeper's second check opens a publication only with the very facts and text it was given; whose facts stand behind a change, what a run opened included
---

## When does a yes open a publication?
- One door: `ws_keeper_held_why()`, asked right before every write. It takes a yes for a publication only with a mark (`second_given` in the job's config) and only while the mark is what `ws_keeper_facts_mark()` gives now: the facts behind the change and the text it puts on the site. No mark, other facts or another text since: a person, reason `sources`.
- `ws_keeper_second_start()` keeps the marks before it asks; where they cannot be kept nothing is asked. A new way to ask the check goes through it.
- Whatever hands a yes on to another change hands the mark on too: `ws_keeper_after_web_follow()` from the draft to its publication (`ws_keeper_facts_mark_on()`).
- The facts of a request are those of its publications alone (`ws_keeper_facts_given()`), so a change beside an article does not take its quotes away. Where all together do not fit, nothing is asked and they wait.

## Whose facts stand behind a change?
- `ws_keeper_facts_jobs()`: the job itself, the jobs whose applied changes stand in the record, and the jobs that wrote what any of these opened: what a run opened counts as behind what it writes.
- An article is made by a `record_new` row and changed by `form` rows, a page by `page_new` and three more kinds: the journal is asked for all of a family, or the writing run is missed.
- From an opened record's writer the way goes on to what that one opened, until a job with facts of its own (the check then asks a quote of every claim). Records a job had opened when its check was given no facts (`second_clean` in its config, each with the mark of its text) are not followed again; what it opened after that check, or a text changed since, is. After 300 jobs (`WS_KEEPER_FACTS_JOBS`) the facts count as missing.
- One of them without its facts, or gone: reason `sources`. One done by an assistant that works outside: reason `agent`. So a duty that opens an article written before facts were kept waits for a person.

## Which ways of reading count?
- Closed by default: `ws_keeper_facts_ways()` names every tool of a run and every kind of `read_module`, `read_site`, `read_report` and `read_watch`. One that stands there not at all counts as sources missing, and a test is red for it. A new tool or kind adds its line: `none`, `opened`, `rows` (whole texts of the records its answer names), `names` (their titles) `closed` (nobody can say whose texts were shown) or `typed` (a stranger can have typed in it).
- `ws_keeper_tool_run()` is the one place every call of a run passes; it keeps `read_shown` and `read_named` in the job's config.
- Titles, those a run is told at its start too, count while the run has no facts of its own: with facts the check asks a quote of every claim. Titles without a record's number count as missing, but for a list the site narrowed to clean texts for a run that knows no words from outside. After the web the list of the site's articles names its records (`titles_of`).
- `none` on purpose though words can stand there: a picture, a stranger's words under a photo, page names beside figures of a report, menus.

## Tried?
- On a sandbox with stand-in answers (confirmed 1, 2026-12-28): written by run 1 and published by run 2, with an edit of another page beside it; a new article from an opened draft; one run that writes and publishes; facts read after the check was asked; a run that listed pages, products and menus and read no source is still published.
- A text changed while its checked publication waits for the quiet hours: where the same run wrote it, only the mark stops it; an earlier run's draft is refused by the permission before (`ws_keeper_own_draft()`).

Tests: `tests/site_keeper_second_facts_test.php`, `tests/site_keeper_second_test.php`.
Related: docs/memory/workspace/site-keeper-second-facts.md, docs/memory/workspace/site-keeper-own-draft.md
