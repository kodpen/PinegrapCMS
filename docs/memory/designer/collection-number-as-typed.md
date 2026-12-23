---
name: collection-number-as-typed
description: Data table number field (site form, Add / Edit Submitted Form, New record window): a text box, how a typed comma, point or thousands mark is read, drawn min and max held by pg_form_rules.js
module: collections, record_new, submitted_form_import
---

## Why is the number field a text box?
- `type=number` reads by the browser's language: Chromium in English drops a typed comma, so 41,03 was saved as 4103 (#18518). `pg_coll_input_attrs()` gives `type=text inputmode=decimal autocomplete=off` and `data-pg-number`, the page's decimal mark.

## How is what is typed read?
- `pg_submitted_form_import_number()` in `pg_coll_check_field()` and `pg_rec_new_values()`, as an imported cell. A comma or a point is stored as a point; `1.234,56` and `1,234.56` are both 1234.56.
- `1,500` is 1500 where the page writes a decimal point, 1.5 where it writes a comma. A lone point is always the decimal: a stored value filled into the box reads back as itself.
- The rows editor (`includes/fn/collection_rows.php`) and the API read with `pg_coll_number_value()`: every comma is the decimal mark there (rows editor: #18542).

## Who holds a designed min and max?
- A text box has none. `holdBounds()` in `assets/js/pg_form_rules.js` (inline on every site form) sets the browser's own sentence with `setCustomValidity()`, taken from a number box in memory; `typedNumber()` there is the reader's twin. The server checks no bounds.

Tests: `tests/collections_inputs_test.php`, `tests/record_new_test.php`.
