---
name: pg-date-unreadable
description: A date or time typed in a form the site cannot read refuses the form with the form to write; which stores, the loaders' label, what takes the mark back
---

## What happens when a date box holds text that is no date?
- A native store (`type="date"`, `datetime-local`, `time`) cannot hold it: `writeParts()` empties the store and `refuse()` in `pg_fields.js` marks it with `setCustomValidity()`: "This could not be read. Write it like this: 31/12/2026" (last day of the year, 17:00, in the site's order and clock, which tells the day from the month). The form is not sent and a designed form writes the sentence under the box.
- A text store keeps the text as typed; the server refuses it.
- The mark goes when the box is read, emptied, set by a script or its form is reset; `refuse()` takes back its own mark only.

## Why?
- `1/15/2027` on a day/month site was sent as an empty date with "Thank you" (#21515, mended in #21468), worse than the browser's own field, which refuses a half typed date.

## Where does the sentence come from?
- `data-pg-unreadable-label` on the script tag, printed by both loaders: `pg_fields_script_tags()` (`core.php`, panel) and `site_datetime.php` (site pages). A new label goes into both, or the site shows English.

Related: docs/memory/ui/pg-date-stores.md, docs/memory/ui/site-datetime-loader.md
