---
name: collection-duration
description: The "Duration" kind of a form's or collection's text box: its unit in the kind, how a length is stored, read, shown, sorted, filtered and summed up, and what an old free text in it does
module: duration_field
---

## What is a duration?
- A length, not a time of day: a finish time, a call, a cooking time, a machine's hours; no cap of 24 hours (six digits of hours). `includes/fn/duration_field.php` holds every rule, `assets/js/pg_duration_kind.js` the designer's part.
- Its unit is a setting, because "1:30" is a minute and a half at a race and an hour and a half in a recipe. `collection_kind` holds both: `duration:minutes`, `duration:seconds`, `duration:milliseconds`.
- So never compare a kind with 'duration': ask `pg_duration_unit($kind)`, '' for another kind. `pg_coll_field_kind()` returns the kind with its unit; a bare `duration` counts in seconds.
- Every form offers it (Form Field, "Kind"); the other kinds only a collection.

## How is it stored?
- Always `HH:MM:SS` with leading zeros and its parts of a second (`01:30:00`, `00:59:07.25`), whatever the unit: a reader that knows no kinds prints it readably and sorts it right below 100 hours, and another unit chosen later changes no stored length. Stored as `01:30`, a minutes field turned to seconds would have read a minute and a half.

## How is it read?
- `pg_duration_read()` everywhere: site form, Add / Edit Submitted Form, edit in place, New record window (all `pg_coll_check_field()`), rows editor, import, Webflow / Wix import, API, the assistants.
- H:MM where the unit is minutes, M:SS or H:MM:SS elsewhere (75:30 is 1:15:30), 9.58 alone only with parts of a second. Comma or point; Arabic, Persian, Hindi and full-width digits.
- Refused with the expected form: a bare number (90 is minutes or hours), letters, parts finer than the unit (never cut off; zeros pass, as a workbook writes 1:30 as 01:30:00). An unchanged value of a finer unit passes (`<id>_was`).
- An import leaves the field empty and names the line (`problem` 'duration').

## What do people see?
- A text box with the ordinary keyboard (number pads have no colon) and the hint `pg_duration_hint()` under it, named by `aria-describedby`; a control that has its own `aria-describedby` keeps the designer's words. Under an input group or floating label, not in it. The canvas draws it too.
- Pages print `pg_duration_shown()`: 1:59:07, 59:07,25, 1:30. The index keeps the stored text (`duration` beside it), so links and conditions read that. Panel boxes show the stored text, which "changed meanwhile" compares.
- A default or address value that is no length is not drawn; the panel warns about the default.

## How does a list use it?
- Order: `pg_duration_order_sql()`, by the seconds, none last both ways. Filters: `pg_duration_filter_sql()`; "is shorter than", "is at most", "is longer than", "is at least" are the four size operators under other labels. A record without a length is neither shorter nor longer.
- `?time=59:07` and `?time=0:59:07` have one canonical (`00:59:07`). A value that is no length lists nothing.
- `includes/record_files.php` calls the same filter, so a listed record's pictures open.

## What happens to answers from before the kind?
- They keep their text and are printed as they are. 59:07 and 1:59:07 sort as lengths; any other text stands last, is told in the summary, and is refused when its record is saved in the panel.

## Summary and API?
- Summary tab: average, shortest, longest (`pg_form_summary_duration_query()`), by SQL.
- API: `kind` 'duration', `duration_unit`, `format`; a value's `seconds` beside the stored text.

## What is left?
- "New collection with pages" does not offer the kind in step 1. The sheet reader rounds a workbook's time to a whole second. 59:07 typed into Excel is 59 hours and 7 minutes there and comes in so.

Tests: `tests/duration_field_test.php`. Related: [[collection-fields]], [[collection-lists]]
