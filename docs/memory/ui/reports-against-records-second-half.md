---
name: reports-against-records-second-half
description: Reports opened on a sandbox with awkward records and compared with SQL (campaigns, surveys, forms, visits by day, Translations screen): what was mended, agreed, or only read (#23529)
---

## Which mark do counts take on a screen, an export or in a sentence?

- `pg_format_number($n, 0)`, the mark of the reader's language: Turkish `1.234`, English `1,234`. `number_format($n)` with one argument writes the English comma in every language; `tests/counts_language_marks_test.php` refuses it under `pinegrap/` (the first install, the migrations and a few import files are left out by name).
- The test does not see a count written bare, `(int) $count`. A screen that writes one figure with the mark and its neighbour without was found twice: the Translations screen and the Summary tab of the submitted forms.
- A script that moves a figure the server drew needs the same mark. `assets/js/translations.js` takes it from `config.thousands`: `figure()` writes it, `bump()` reads past it, `text()` puts it into a sentence for a value of type number and leaves strings alone. The `data-*` attributes hold the bare number.

## How is a product that is gone named in Visitors by kind?

- By the name on its last order line (`pg_event_visitors_read()`), so two deleted tickets are two rows. "A deleted product" is left for one no order line names.

## When does a campaign say 100%?

- Only when nobody waits: `pg_email_campaign_percent()` gives 0 for an audience of nobody and at most 99 until the last mail is done. 999 of 1,000 rounded to 100% on the campaign list, and 0 of 0 read 100%.
- The list, the campaign's own screen and the summary of a sending ask the same function.

## Why was a survey's score text in Excel?

- It was formatted for the screen and written as a string, `+33` too. `pg_feedback_report_score_number()` hands the sheet a number.

## What agreed with its records?

- Visitor report by day, by year and month and by country in a zone with clock changes: the first and last second of 8 March and 1 November 2026, 31 December to 1 January, a visit with no country. Table, total, chart and CSV hold the same counts.
- The level "Day" alone is the day of the month: 1 November and 1 December are one row, as the levels year, month and day are parts of a date. The line of the ready reports uses all three.
- SMS campaign of 1,200 texts (sent, waiting, expired, failed for two reasons, uncertain): 1,153 queued and 47 expired on the list and on its screen; nobody queued shows no share.
- Submitted forms: 1,500 of one form, the Summary tab's counts and shares, 1,500 rows in the Excel file.
- Bookings agenda: the first and last second of a day, across midnight of 31 December, a staff member taken off the list. A booking service has no delete in the panel, so an agenda row without a service name comes only from the database.

## What was read and not opened with records?

- Courses, Workspace time (My time, a channel's week), polls, flow counts, the digest's facts, the watch's figures, membership warnings: no fault seen in the code.
- The Workspace has no sprints or goals, support has no report, `seo_links.php` is a library without a screen of its own.
