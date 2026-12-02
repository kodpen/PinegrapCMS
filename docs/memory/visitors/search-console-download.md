---
name: search-console-download
description: Search Console daily download: the 97-day first window, the 3-day re-read, synced_to as the last day Google gave figures for, top lists grouped by row_key
module: search_console
---

## Which days does a download read?
- The first time, or on an empty table (`pg_gsc_resume_day()`): 97 days up to yesterday (`pg_gsc_sync_range()`). After that, from three days before `synced_to` up to yesterday, never further back than the window.
- Why 97 and not 90 (#12868): the screen's 90-day period ends on the last day with figures, two or three days before yesterday; a 90-day window left that period's first days unread, counted as zero for three months after linking or a restore.

## What does `synced_to` hold?
- The last day Google gave the site's totals for (`pg_gsc_synced_day()`); when Google gave none, it stays where it was. "Figures up to" and the download notice (`pg_gsc_sync_notice()`) show it; with none: "Google has no search figures for the site yet."
- Why (#12868): it held the last day asked for (yesterday). Google publishes late, sometimes a week late; the 3-day re-read then never reached a day published after it, which stayed zero in every report.
- A run stopped by its budget saves nothing to `synced_to`; the next run reads the same days again.

## How are the top searches and pages grouped?
- By `row_key`, the sha1 of the exact text (`pg_gsc_top()`). The table's `utf8mb4_unicode_ci` takes "ödev"/"odev", "ılık"/"ilik", "/Page"/"/page" as equal; grouping by the column merged searches Google counts apart (#12868).
