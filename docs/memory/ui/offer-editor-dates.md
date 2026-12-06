---
name: offer-editor-dates
description: Offer editor dates (Options → Validity): a day the month does not have is no date, and the server's date message goes when a date or the period is edited
---

## When is a typed date no date?
- `displayToIso()` in `assets/js/offer_editor.js` reads the site's format (d/m/yyyy or m/d/yyyy) and returns '' for a day the month does not have (31/2, 0/5, 1/13), as the server's `_pg_offer_valid_date()` (`checkdate()`) would refuse it.
- With '' the dates' line says "Please enter a start date and an end date." and the button counts it ("Create · 1 to fix").
- Before (PR #13271), 31/2/2026 became `2026-02-31`: Create was offered and the save was refused.

## When does the server's date message go?
- `serverErrors['offer.dates']` shows under the dates (`renderOptions()`). `datesEdited()` drops it on an edit of the start or end date (change and input) and on the period buttons (Open-ended, Date range).
- Before (PR #13271), it stayed until the next save, under an Open-ended offer too.

Tests: `tests/offer_editor_validation_test.php`.

Related: docs/memory/ui/offer-editor.md
