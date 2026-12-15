---
name: list-editor-twin-values
description: How the editor's _swListOffset() and _swUrlParamName() read a stored value that is not a plain number or name, alike with pg_sw_list_offset() and pg_sw_url_param_name() on the page
module: widgets
---

## Which offset does the "Skip the first records" box show for a loose value?
- The one the page skips: `_swListOffset()` reads the value as PHP's `(int)` in `pg_sw_list_offset()` does. `'1e3'` is 1000 (an exponent counts), `'12abc'` is 12, `true` is 1, a list or an object is 0, a float is cut toward zero; then 0 to 100000.
- A text is read after spaces, tabs, line breaks, vertical tabs and form feeds only: a no-break space before the number leaves 0, as on the page.
- Before the fix the editor used `parseInt()`: `'1e3'` showed 1 and `true` showed 0 while the page skipped 1000 and 1.

## Which URL parameter names does the editor keep for a loose value?
- Only a text can be a name in `_swUrlParamName()`; `true`, `false`, numbers and lists give '' as `pg_sw_url_param_name()` does (it takes a string or an int, and an int never matches the pattern).
- Trimmed as PHP's `trim()`: spaces, tabs, line breaks, NUL and vertical tab, never a no-break space or a byte order mark, so `" author"` is no name on either side.
- Lowered in ASCII only, as `strtolower()`: the Kelvin sign `K` (U+212A) does not become `k`.
- Before the fix the editor kept `"true"` for a bool and trimmed a no-break space, so the panel showed a usable filter or page parameter the page then left out.

## Where is it tested?
- `tests/widget_list_paging_test.php` `test_list_editor_twins_read_values_as_the_page` runs both twins in Node over the same values and compares them with the PHP functions; it is skipped when Node is not installed.
