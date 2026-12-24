---
name: form-list-view-field-columns
description: Which order-by and filter fields a form list view can store: the one list in code, plain text columns, what a reader does with another word, the screen's refusal
module: forms
---

## Which fields can a form list view sort and filter by?
- `''` (none), a value of `pg_form_list_view_field_values()` (`includes/fn/forms.php`, the only list; `random` for the first order-by only), or the id of one of the form's own fields. `pg_form_list_view_field_allowed()` says whether a posted value is one of these. The star rating is an order only (`designer/record-list-order-by-stars.md`). Tested in `tests/form_list_view_field_test.php`.
- Order Number and Paid of `get_standard_fields_for_view()` are layout variables: the screen does not offer them to sort or filter by. While the columns were ENUMs it did, on a site with paid forms, and saved them as empty.
- `form_list_view_pages.order_by_1_standard_field` to `_3` and `form_list_view_filters.standard_field` are VARCHAR(40) (ENUMs until 11.0.374). A new field needs its word in the list and its column in `get_standard_fields_for_view()`, no schema step.

## What does a reader do with a stored word outside the list?
- An order-by gives no order (`pg_form_list_view_order_field()`; a number too, which was read as a form field's id); a filter closes the list (`pg_form_list_view_filter_problem()`, all six readers; `pg_record_list_classic_settings()`).
- `create_or_update_page_type_record()` empties such an order-by, so a row the site migration (`migration.php`) brings from another site cannot carry one.

## What did the address_name fix change (#5697, PR #6407)?
- Symptom: a view set to sort or filter by the address name was saved with an empty field; the output (`get_form_list_view.php`) already handled `address_name`, only the columns could not hold it.
- Step 11.0.164 appended `address_name` to the four lists; it leaves a plain text column alone.
- `edit_form_list_view.php` checks the three order-by fields and every filter row with an operator before anything is written; a value outside the list shows an error and returns to the screen.

## What does a filter value on a date, date and time or time field store?
- `pg_form_list_view_filter_value_for_storage()` converts only a whole date, date and time or time (a date alone on a date and time field is that day); other text such as `2026` for "contains" is stored as typed. `pg_form_list_view_filter_value_for_screen()` formats only a stored ISO value. Before, `2026` was stored as `0000-00-2026`, matched nothing and reopened as `//2026`. Tests `tests/form_list_view_filter_value_test.php`.

## Which browse field can Expand by Default name?
- Only a ticked browse field: the list expands nothing else. Picking a field ticks its browse box, unticking that box clears the pick, and the save keeps an unticked one as 0 (`pg_form_list_view_browse_default()`, `tests/form_list_view_browse_default_test.php`).

## What do the result limits accept?
- Maximum Number of Results and Maximum Number of Results Per Page: a whole number from 0 to 4294967295, empty is 0 (no limit); anything else shows an error and nothing is saved (`pg_form_list_view_result_limit()`, `tests/form_list_view_result_limit_test.php`). The boxes take no minus sign; the unsigned columns used to store `-5` as 0, no limit.
