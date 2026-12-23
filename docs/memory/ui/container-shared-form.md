---
name: container-shared-form
description: add_container.php and edit_container.php draw and check the container form through includes/forms/container_form.php; wide layout, limits, the site's units, required boxes, the list's figures
---

## What is shared?
- `includes/forms/container_form.php` (loaded with `require_once(PG_FUNCTIONS_DIR . …)` after `init.php`): `pg_container_form_cards()` (the form and status columns), `pg_container_form_status_row($label, $value)`, `pg_container_form_layout($cards, $buttons)` (the row with the sticky save bar), `pg_container_form_script()` (the Summary, printed after `</form>`). PR #2514.
- Also `pg_container_form_validate()` and `pg_container_form_save()` (the UPDATE, used by the edit screen and the list's quick edit). Their `$metric` argument: `container-form-units.md`.
- A screen keeps its gates, prefill (edit: record values, weight and cost blank when 0), the form tag, the edit screen's hidden `id`, its buttons (edit adds Delete), the error redirect and the INSERT (create).

## How is the screen laid out?
- The product_builder pattern (`ui/edit-screen-wide-layout.md`, B11): the form column holds Options (name, cost) and Package (the Dimensions fieldset and Weight); the sticky status column holds Status (the Enabled switch) and a Summary of the dimensions, weight and cost in the shown units, kept current by the script; edit adds Last Modified.

## What does the edit call change?
- It passes the posted `id`: the name check (`db_q`, `name = ? AND id != ?`) then leaves the container itself out. The create call passes 0, which no row has.

## How are the dimension boxes named?
- `Dimensions` is the `<legend class="form-label fs-md">` of a `<fieldset>` holding one `row g-3` (`#container_dimensions`) of three boxes (`col-12 md:col-4`), each with its own visible `<label for>` (`Length`, `Width`, `Height`) and a `form-adorn form-adorn-end` with the `aria-hidden` unit. Test: `tests/commerce_form_group_names_test.php`.

## Which figures are refused?
- `pg_container_number_check($value, $max, $positive)` gives '', 'number' or 'max'. Length, width and height must be above zero at four places; weight and cost may be blank or zero, never negative or non-numeric. The cost is checked as the save reads it (`pg_container_cost_problem()`, `pg_parse_amount()`), thousands separators included; before #14024 the list's quick edit refused "1.250,00" and checked "1.250" as 1.25 while storing 1250.
- Every figure fits its column: dimensions and weight `decimal(12,4) unsigned` (`pg_container_dimension_max()`, 99999999.9999; in metric units `container-form-units.md`), cost `int(10) unsigned` cents (`pg_container_cost_max()`, 42949672.95). A name over 100 characters is refused before the uniqueness check. (#5832, non-strict sql_mode stored 0 or the limit.)
- The boxes are text boxes with a decimal keyboard (`decimal-boxes-are-text.md`), so only the save holds the bounds; the edit screen fills them with the panel's decimal mark. Test: `tests/container_form_test.php`.

## How are the dimensions marked required?
- The three dimension labels print the `pg-required-marker` star themselves and the boxes carry `required` in the HTML; `pgInjectAriaAndRequiredMarkers()` adds no second star to a label that has one. Before UN2 a script moved `required` between the inch and cm rows, because a required box hidden with `d-none` blocked the save silently (#5834).

## How does All Containers print a row?
- Active: a `bi-check-circle` with `aria-hidden` and a `visually-hidden` Yes; an inactive row says No. The old `material-icons` text was read aloud (#5835).
- Row cells come from `pg_container_list_cells()` (`includes/fn/container_list_edit.php`, quick edit: `list-table-quick-edit-containers.md`). Length, width, height and weight through `pg_container_format_measure()` (panel separators, trailing zeros dropped) converted to the site's units by `pg_pb_measure_for_screen()`, with `pg_measure_unit_label()`; sorted by the stored figure.
