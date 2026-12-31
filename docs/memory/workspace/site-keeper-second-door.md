---
name: site-keeper-second-door
description: A yes of the Site keeper's second check opens a publication only with the very facts and text it was given; a publication needs two; whose facts stand behind a change, what a run opened included
---

## When does a yes open a publication?
- One door: `ws_keeper_held_why()`, asked right before every write. It takes a yes for a publication only with a mark (`second_given` in the job's config) and only while the mark is what `ws_keeper_facts_mark()` gives now: the facts behind the change and the text it puts on the site. No mark, other facts or another text since: a person, reason `sources`.
- `ws_keeper_second_start()` keeps the marks before it asks; where they cannot be kept nothing is asked. A new way to ask the check goes through it.
- Whatever hands a yes on to another change hands the mark on too: `ws_keeper_after_web_follow()` from the draft to its publication (`ws_keeper_facts_mark_on()`).
- The facts of a request are those of its publications alone (`ws_keeper_facts_given()`), so a change beside an article does not take its quotes away. Where all together do not fit, nothing is asked and they wait.

## How often is a publication asked?
- Architect (2026-12-30): twice, by two questions that do not see each other, and two yeses alone open it. Asked once, 5 of 62 untrue sentences passed, asked twice 1; the figures hold for the model they were counted on.
- The second is a call of its own with the same question, text and quotes. After a no, or an answer that cannot be relied on, none is asked: that answer's reason stands on the card.
- `ws_keeper_second_twice()` names what needs both: a publication, and a draft whose yes goes on to its publication. Each change has its own two; every other change of a call is settled by the first answer, and what got a no is not in the second call.
- A first yes is kept apart (`second_first`: request and mark). The yes of another request for the same mark goes into `second_seen` with `twice`; without it the door says `second`. So a run that ends in between, or whose limit is reached (`ws_keeper_second_again()`), leaves the text to a person.

## Whose facts stand behind a change?
- `ws_keeper_facts_jobs()`: the job itself, the jobs whose applied changes stand in the record, and the jobs that wrote what any of these opened: what a run opened counts as behind what it writes.
- An article is made by a `record_new` row and changed by `form` rows, a page by `page_new` and three more kinds: the journal is asked for all of a family, or the writing run is missed.
- From an opened record's writer the way goes on to what that one opened, until a job with facts of its own (the check then asks a quote of every claim). Records a job had opened when its check was given no facts (`second_clean` in its config, each with the mark of its text) are not followed again; what it opened after that check, or a text changed since, is. After 300 jobs (`WS_KEEPER_FACTS_JOBS`) the facts count as missing.
- One of them without its facts, or gone: reason `sources`. One done by an assistant that works outside: reason `agent`. So a duty that opens an article written before facts were kept waits for a person.

## Tried?
- On a sandbox with stand-in answers (confirmed 1, 2026-12-28): written by run 1 and published by run 2, with an edit of another page beside it; a new article from an opened draft; one run that writes and publishes; facts read after the check was asked; a run that listed pages, products and menus and read no source is still published.
- A text changed while its checked publication waits for the quiet hours: where the same run wrote it, only the mark stops it; an earlier run's draft is refused by the permission before (`ws_keeper_own_draft()`).

Tests: `tests/site_keeper_second_twice_test.php`, `tests/site_keeper_second_facts_test.php`, `tests/site_keeper_second_test.php`.
Related: docs/memory/workspace/site-keeper-second-ways.md, docs/memory/workspace/site-keeper-second-facts.md, docs/memory/workspace/site-keeper-own-draft.md
