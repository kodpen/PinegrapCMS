---
name: accessibility-statement-page-count
description: Accessibility statement widget's known-limitation row: __limit_pages_text says "1 page" / "3 sayfa", __limit_pages stays the bare number for older saved trees
module: widgets_accessibility
---

## How is a row's page count worded?
- `__limit_pages_text` is the whole phrase, count and word, from `pg_a11y_pages_text()`: "1 page" / "3 pages", Turkish "1 sayfa" / "3 sayfa" (keys `{var:1} page` and `{var:1} pages`). The starter tree prints only it.
- `__limit_pages` stays the bare number: statement pages saved before the phrase token keep their own " pages" text after it and read as before ("1 pages" / "1 sayfalar") until the widget is placed again. Symptom fixed: "…): 1 sayfalar" on a Turkish site.

## Why not change `__limit_pages` itself?
- A saved statement page has the count token followed by its own " pages" text; a phrase in `__limit_pages` would read "3 pages pages". Old trees keep the old wording; a new or re-placed widget gets the right one.
