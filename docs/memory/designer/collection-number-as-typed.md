---
name: collection-number-as-typed
description: Data table number field (site form, Add / Edit Submitted Form, New record window): a text box, how a typed comma, point or thousands mark is read, drawn min and max held by pg_form_rules.js
module: collections, record_new, submitted_form_import
---

## Why is the number field a text box?
- `type=number` reads by the browser's language: Chromium in English drops a typed comma, so 41,03 was saved as 4103 (#18518). `pg_coll_input_attrs()` gives `type=text inputmode=decimal autocomplete=off` and `data-pg-number`, the page's decimal mark.

## How is what is typed read?
- `pg_submitted_form_import_number()` in `pg_coll_check_field()` and `pg_rec_new_values()`, as an imported cell. A comma or a point is stored as a point; `1.234,56` and `1,234.56` are both 1234.56.
- `1,500` is 1500 where the page writes a decimal point, 1.5 where it writes a comma.
- `1.500` where the page writes a decimal comma can be read two ways (1500, or 1.5 with three decimals) and is refused with both ways to write it: "Please write Price as 1500, or as 1,500 if a fraction is meant." (`pg_submitted_form_number_ways()`, #19201). Architect (2026-12-23), after a price typed as 250.000 was stored as 250 without a word: nothing is guessed. Only one to three digits, not starting with 0, a point and three digits: 0.250 and 1234.567 have one reading.
- A stored value filled into the box passes: Edit Submitted Form posts it as `<field id>_was`; so does the form's own default value.
- Where: `pg_coll_check_field()` (site form, Add / Edit Submitted Form, the Preview's panel) and `pg_rec_new_number_refusals()` (New record window). A caller that has read the number itself (the API, the assistant's new record, the window's second check) sets `number_read` on the field.
- An imported file is not asked: its export writes 1.234 with a point, a lone point is the decimal there.
- The rows editor (`includes/fn/collection_rows.php`) and the API read with `pg_coll_number_value()`: every comma is the decimal mark there (rows editor: #18542).

## Who holds a designed min and max?
- A text box has none. `holdBounds()` in `assets/js/pg_form_rules.js` (inline on every site form) sets the browser's own sentence with `setCustomValidity()`, taken from a number box in memory; `typedNumber()` there is the reader's twin. The server checks no bounds. For a number with two readings it says nothing: the server asks.

Tests: `tests/collections_inputs_test.php`, `tests/record_new_test.php`.
