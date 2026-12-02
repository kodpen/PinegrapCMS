---
name: list-table-quick-edit-containers
description: All Containers list quick edit (includes/fn/container_list_edit.php): the fields, the units, the container screen's own check and save, who may change them
module: container_list_edit
---

## Which cells change?
- Every value `edit_container.php` changes (`pg_container_quick_edit_columns()`): Name, Enabled (Yes/No), Length, Width, Height, Weight and Cost. Text: Created, Last Modified. `tests/container_list_edit_test.php` fails for a new column that is neither.
- Sizes and the weight are shown and typed in the site's Units choice (UN2, `commerce/product-screen-units-and-commission.md`). A field opens with the figure converted as the screen shows it (`pg_container_quick_value($field, $row, $metric)`: cm to 3 places, kg to 4, imperial at up to four), no thousands separator, in the site's decimal style; a zero weight or cost opens blank, as on the screen.
- Only the changed figure goes through the conversion: the form gets the other figures as stored (`pg_container_quick_form_values()`) and validate and save get `pg_container_quick_metric_fields($field)`, the changed size or weight on a metric site. Re-converting all four rounded the untouched ones (1.0001 in came back 1.0000).

## Who may change them?
- The container screen's rights (`validate_ecommerce_access()`): role below User, or a User with `manage_ecommerce`. `view_containers.php` answers `pg_list_edit_request()` before its own access check, so a refusal is JSON.

## How is a change checked and written?
- `pg_container_quick_update()` fills a throwaway liveform (`container_quick_edit`) with the stored container as the screen opens it plus the one change (`pg_container_quick_form_values()`; Enabled off is posted empty, like the unticked switch), runs the screen's `pg_container_form_validate()` and writes with `pg_container_form_save()`, the save the edit screen uses too (one parameterised UPDATE; a failed `db()` UPDATE used to reach `mysqli_num_rows(false)`). The first field error is the refusal's message; it logs "container (…) was modified".
- The answer is the row read again (`pg_container_list_sql($id)`, `pg_container_list_cells()`): every cell, so the name's enabled/disabled colour and Last Modified follow.

Related: docs/memory/ui/list-table-quick-edit-values.md, docs/memory/ui/list-table-quick-edit.md
