---
name: visitor-pages-hunt
description: Bug hunt of the Visitors "Pages and Google" section and visitor_pages.php (2026-12-19): what was read, fixed and left open
module: visitor_pages
---

## Which area and files?
- `includes/fn/visitor_pages.php` (key, join, sort, window, records, scores, page days, busiest day); callers read: `includes/visitors/pages.php`, `includes/api/resources/visitors.php` (`GET /reports/pages`). Tests: `tests/visitors_pages_hunt_test.php`. PR `[iş] Bug hunt — Visitors pages and Google`.

## What was fixed?
- A domain property downloads both http and https addresses of the site's host (`pg_gsc_page_filter()` is `^https?://host/path`), but the label cut only the site's own scheme: `http://www.example.com/about` became the key `www.example.com/about`, a second row beside `about`, linked to a wrong address. `pg_visitor_pages_google_path()` cuts against the address's own scheme.
- A period longer than the download (a year asked, 97 days read after linking) counted the visits of days without any Google figure, and the note said every figure covers days Google published. The window now starts no earlier than `pg_gsc_oldest_day()` (`pg_visitor_pages_window_of()`). A period that ends before that day has no Google day: `pg_visitor_pages_window_of()` returns it unclipped with `google => false`, and the section draws it as not linked, with its own note (#16807).
- The period picker named the unclipped period while the Google columns counted from the first downloaded day: a clipped window now names its days over the Google columns (#16898, `visitors-pages.md`).
- `pg_visitor_pages_sort()` with an unknown column raised a warning and left the order to chance; it sorts by visits.

## What read clean?
- The key: slashes, case, `.html`, query and fragment cut, `?r=` kept, encoded and upper-case Turkish letters (dotted İ folds the same on both sides; the `utf8mb4_unicode_ci` page lookup ignores the combining dot), home names and aliases, sub-folder sites (the property path is cut), an empty stored name.
- The join: Google-only rows 0 visits, a page Google never showed null (dashes), sums of two Google rows of one key, click rate and position recomputed from the sums with impressions as weight.
- Sort ties (visits, then key), nulls last. Busiest day: the earliest of equal days, null without views. Page days and views read from `visitor_content_hourly`, visits from `pg_visitor_breakdown()`.
- Escaping: the label, title, form name and link are `h()`; the path in the link is `encode_url_path()`d under the site base. Every text is `lang()`.

## What is left open?
- A row of another host (only after a host change, since the filter keeps the site's host) links under the site base. Not seen in practice.
- `GET /reports/pages` reads its own window without clipping to the Google days; its callers get `from`/`to` and the figures of those days.
