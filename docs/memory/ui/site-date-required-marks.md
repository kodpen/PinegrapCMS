---
name: site-date-required-marks
description: A required or refused date, date-and-time or time field with a hidden store: the box takes its marks and its focus, is drawn refused, and a designed form's text goes after it
module: site_datetime
---

## What does the box take from its hidden store?
- `aria-required`, `aria-invalid`, `aria-describedby` and `is-invalid` (`followMarks()` and `watchMarks()` in `assets/js/pg_fields.js`), kept by a MutationObserver and the store's `invalid` event; a focus the store gets goes on to the box (its calendar opens).
- Before (bug hunt of the site date control, 2026-12-08) the browser's refusal and a designed form's check focused the hidden store, so a keyboard user typed blind, and a screen reader heard nothing on the box.

## How is it drawn?
- `assets/css/pg_datetime_site.css`: the box is drawn refused when its store is `:invalid` in a `.was-validated` form or the box is `is-invalid`. Before, a checked designed form showed Bootstrap's green tick over an empty required date.
- A designed form's error text (`place()` in `pg_cf_validation_script()`) goes after the box, not between the store and the box (above the field).

## What is left?
- The browser's own bubble on a classic form still points at the store's spot, left of the box.

## Where is it tested?
- `tests/site_datetime_hunt_test.php`.

Related: docs/memory/ui/site-native-date-inputs.md, docs/memory/ui/date-field-read-only.md
