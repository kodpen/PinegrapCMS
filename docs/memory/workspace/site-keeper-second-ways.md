---
name: site-keeper-second-ways
description: Which ways of reading of a Site keeper's run count as sources for its second check (ws_keeper_facts_ways()); what a new tool or kind has to name
---

## Which ways of reading count?
- Closed by default: `ws_keeper_facts_ways()` names every tool of a run and every kind of `read_module`, `read_site`, `read_report` and `read_watch`. One that stands there not at all counts as sources missing, and a test is red for it. A new tool or kind adds its line: `none`, `opened`, `rows` (whole texts of the records its answer names), `names` (their titles) `closed` (nobody can say whose texts were shown) or `typed` (a stranger can have typed in it).
- `ws_keeper_tool_run()` is the one place every call of a run passes; it keeps `read_shown` and `read_named` in the job's config.
- Titles, those a run is told at its start too, count while the run has no facts of its own: with facts the check asks a quote of every claim. Titles without a record's number count as missing, but for a list the site narrowed to clean texts for a run that knows no words from outside. After the web the list of the site's articles names its records (`titles_of`).
- `none` on purpose though words can stand there: a picture, a stranger's words under a photo, page names beside figures of a report, menus.

Tests: `tests/site_keeper_second_facts_test.php`.
Related: docs/memory/workspace/site-keeper-second-door.md, docs/memory/workspace/site-keeper-second-facts.md
