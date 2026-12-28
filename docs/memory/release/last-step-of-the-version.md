---
name: last-step-of-the-version
description: The last migration step of 2026.11.0 (11.0.450): notes of features that landed after their columns, one new search index and page cache; no step stands behind it; where a note is read
---

## What does the last step of 2026.11.0 do?
- It writes the notes of 25 features whose tables and columns came before them (#21213) and whose steps said nothing. Each was read against its landed PR; a deposit (#20387) and finer prices (#20596) were worded anew.
- A shop with the new Stripe or PayPal Checkout set up (`connect_apps`) also reads that its webhook needs the event for a failed refund (#21172). 2026.4.10 had neither webhook, so this reaches sites of an earlier beta.
- It calls `pg_search_index_rebuild_soon()` and `pg_page_cache_bump()` once each, behind `function_exists()`. It has no schema change.

## Why does it stand behind every other step?
- What a page shows may change with any step, so the index and the kept pages are made anew after all of them. `pg_page_cache_bump()` needs `config.page_cache_generation` (11.0.29) and does nothing before it.
- A new step of 2026.11.0 goes in front of it; `tests/version_end_step_test.php` fails otherwise.

## Why does a second run do no harm?
- `pg_search_index_rebuild_soon()` drops the place of a pass under way (a file) and moves two times of `cron_runs` back, so the next scheduled run reads every page again. The old index answers searches until then.
- `pg_page_cache_bump()` raises one number, so kept pages are drawn again when they are asked for. A run more costs one indexing and one drawing.
- Step 11.0.388 asked for the index once already and keeps a mark; this step keeps none, so Repair Software asks again each time.

## Where does a person read a step's note?
- Not on the screen of an update that went well: it shows the version with its counts and never prints the notes. `pg_install_notes` (`install/index.php`) is printed only under an error, for the version that stopped. 2026.4.10 did the same (tried 2026-12-28, Turkish and English: the browser receives all notes, the page shows none).

Related: docs/memory/release/how-to-add-migration.md, docs/memory/release/columns-ahead-schema-batch.md
