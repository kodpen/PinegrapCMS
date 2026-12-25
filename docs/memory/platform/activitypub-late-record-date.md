---
name: activitypub-late-record-date
description: Which published date a record carries to Fediverse followers when it comes on the site long after it was sent (completed, approved, a field changed), and which records keep an older date
module: activitypub_outbox
---

## Which date does a record's Article carry?
- `pg_ap_record_date()` (pure) decides, in this order: the date its first Create at that address carried, read from the log (so every Update, the outbox collection and the article's own address say the same); the moment it came on, when it opened by itself after an earlier sweep; else its natural date: its own (`pg_ap_record_own_date()`: a planned one, `activitypub-planned-post-date.md`, or an old one typed), else the day it was sent.
- Mastodon puts a post in home timelines only while `published` is under six hours old (`Status::REAL_TIME_WINDOW`), so before PR #19792 a record completed weeks after it was sent stood on the profile alone, dated the day it was sent (#19694).

## When has a record "opened by itself"?
- `pg_ap_opened_records()`: its row was there at the last sweep (`forms.id` at most the highest id then), it was not published, it does not wait for its turn (20 a sweep), and its form had the same record page with the same filters.
- So these keep their natural date: a new row (an import's, sample records, a backlog of a stopped job), a form just chosen or chosen again, a record page exchanged or its filters edited, and all records at the first sweep after the update.
- A record with a date of its own keeps it even then: the publish date field's, or an imported one's old site date (`pg_ap_record_imported()`: an `import_items` row, sent before the import started).

## Why the row's id?
- `submitted_timestamp` cannot tell: only the site importer and the sample records write an old one, every other way in (visitor form, panel, API, CSV import, collections) writes now. `forms` has no "made at" column; its id grows with each row.

## What does the sweep leave for the next one?
- `config_text` `ap_outbox_openings`, JSON: `row` (last id), `forms` (form page id => mark of page and filters), `wait` (ids whose turn did not come; `true` above 4,000: no record counts as opened until they are sent).

## What is not told apart?
- An imported draft completed later keeps the old site's date. A record changed between the same two sweeps as its form's page or filters keeps its natural date.

## Which date should another reader use?
- `pg_ap_record_published()`, as the share card, the structured data and the sitemap do (`article-published-date.md`): it needs no log. For an old date typed it gives the day the record was sent, where the Fediverse keeps the old date.

## Where are the tests?
- `tests/activitypub_late_record_test.php` runs the sweep over arrays. Tried on a sandbox (a US Central site with the news design, a receiver with tombstones and the six hour window).

Related: docs/memory/platform/activitypub-outbox.md, docs/memory/platform/activitypub-put-back.md
