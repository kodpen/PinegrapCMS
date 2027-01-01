---
name: site-keeper-second-facts-standing
description: Site keeper: when a change of the words of an article already on the site waits because the facts of its run cannot be given to the second check, and when it needs none
---

## When does a change of a standing article wait for want of facts?
- Architect (2027-01-01): where the facts cannot be given, the second check is not asked and the change waits for a person, with the same reasons as a new article (`sources`, `factless`, `refused`). Before, it was asked without the sources and decided with less.
- `ws_keeper_facts_short()`: an update of the answers of a form that is complete, no publication, by a run that read outside, where `ws_keeper_facts_behind()` gives null for the run and for what it opened.
- Facts cannot be given when they are longer than 40,000 characters, when a source was read whole, where the run or a writer of what it opened may search the web, or where that writer is gone.

## When does it need none?
- A run that itself read nothing outside and may not search the web, one that only mends or links old articles: it is asked as before, whatever those articles were written from. "None needed" and "could not be given" are told apart by what the run's own config holds (`read_apart`, `read_facts`, `read_facts_long`, `read_whole`, `web_search`, `research`).
- Drafts, pages, products and other kinds: as before.

## What is the known limit?
- Quotes stored before 2026-12-31 have no whole sentence, so they count as facts that are not there. Architect (2027-01-01): the old form is not read, on purpose, nor converted.

Tests: `tests/site_keeper_second_facts_test.php`.
Related: docs/memory/workspace/site-keeper-second-facts.md, docs/memory/workspace/site-keeper-second-door.md
