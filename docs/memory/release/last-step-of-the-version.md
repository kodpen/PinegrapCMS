---
name: last-step-of-the-version
description: The last migration step of 2026.11.0 (11.0.454): notes of features that landed after their columns, one new search index and page cache; no step stands behind it; where a note is read
---

## What does the last step of 2026.11.0 do?
- It writes the notes of 25 features whose tables and columns came before them (#21213) and whose steps said nothing. Each was read against its landed PR; a deposit (#20387) and finer prices (#20596) were worded anew.
- A shop with the new Stripe or PayPal Checkout set up (`connect_apps`) also reads that its webhook needs the event for a failed refund (#21172). 2026.4.10 had neither webhook, so this reaches sites of an earlier beta.
- It calls `pg_search_index_rebuild_soon()` and `pg_page_cache_bump()` once each, behind `function_exists()`. It has no schema change.

## Which notes still wait for their feature?
- #20547: "Accounting: goods can be made from other goods: what goes in leaves the stock at its cost, and what comes out takes that cost. The stock moves you already have stay as they are."
- #22526: "Products: a product can say what it contains, and its price per kilo, litre, metre or piece then stands beside its price. No product has a content yet."
- Before the version is cut, the job that makes the feature usable adds its line to `upgrade_2026_11_0_version_end()`, through `lang()` with its Turkish, and takes it out of here. That is no step of its own. After the cut never there: the sentence belongs to a note of the version open then.

## What happens to schema whose feature is not in at the cut?
- Architect (2026-12-28): the tables of likes, of makes and a product's content ship as they are, as their plans go on (`columns-ahead-of-their-readers.md`). No menu, filter, designer source, API entry or export column offers them before their job lands.
- A job dropped before the cut: its schema leaves where it was added. After the cut it is a released version's schema and stays; taking it out is a question to the owner, by a step of the version open then.

## Why does it stand behind every other step?
- What a page shows may change with any step, so the index and the kept pages are made anew after all of them. `pg_page_cache_bump()` needs `config.page_cache_generation` (11.0.29) and does nothing before it.
- A new step of 2026.11.0 goes in front of it; `tests/version_end_step_test.php` fails otherwise.

## Why does a second run do no harm?
- `pg_search_index_rebuild_soon()` drops the place of a pass under way (a file) and moves two times of `cron_runs` back, so the next scheduled run reads every page again. The old index answers searches until then.
- `pg_page_cache_bump()` raises one number, so kept pages are drawn again when they are asked for. A run more costs one indexing and one drawing.
- Step 11.0.388 asked for the index once already and keeps a mark; this step keeps none, so Repair Software asks again each time.

## Where are its notes read?
- Under "What changed on this site" on the Update screen, the two about a webhook under "To do after this update" (`platform/update-screen-notes.md`). Why an order line was sold without tax (#21157) is a technical line: only India's papers read it.

Related: docs/memory/platform/update-screen-notes.md, docs/memory/release/how-to-add-migration.md, docs/memory/release/columns-ahead-schema-batch.md
