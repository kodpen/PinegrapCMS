---
name: list-icon-words-hidden
description: Products list Enabled mark reads Yes, the icon before the Contacts and Forms list filters is hidden from screen readers; what the Excel export writes for the mark, where the same word is still read
module: product_list
---

## How is the Enabled mark of the Products list read?
- As "Yes": `pg_pb_list_cells()` (`product_builder.php`) prints `<span class="material-icons" role="img" aria-label="Yes">task_alt</span>`, the same markup as `pg_list_table_check_cell()`. The list and the answer to a quick edit both take it from there. It was read as "task_alt" (issue #18294).
- `pg_list_view_export_text()` writes the name of a `role="img"` mark, so the exported Enabled column holds Yes; a bare icon was exported as an empty cell.

## How is the icon before a toolbar filter written?
- `<label class="input-group-text material-icons" aria-hidden="true" title="…" for="…">`: the icon's word ("visibility", "groups", "format_list_bulleted") is silent, a click on it still focuses the list. The `<select>` carries its own `aria-label`, as a hidden label names nothing.
- So on Contacts (Content that viewed, Group) and on Submitted Forms (Custom Form, with Advanced Filters on or off).

## Where is the icon's word still read?
- The other check columns of the Products list (`$check` in `pg_product_list_row()`, `includes/fn/product_list.php`: Taxable, Shippable, Free Shipping …) and the filter icon of the Users list (`view_users.php`).

Test: `tests/list_icon_marks_test.php`.
