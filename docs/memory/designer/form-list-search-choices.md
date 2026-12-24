---
name: form-list-search-choices
description: Which names the designer's "Searchable fields" of a form data list offers beside the form's fields, where they come from, what one switch writes, and for whom the search reads the record's columns
---

## Which names does "Searchable fields" offer?
- The form's fields, then the columns of the record the search can read: reference code, record number, sender's name, sender, order number (only when `forms` has the fee columns). [[form-list-search-record-columns]] says how each is matched.
- The names have one list, `pg_sw_list_search_names()` in `includes/fn/widgets_list_search.php`. `pg_sw_list_search_choices()` adds the labels and leaves out a name the form has a field for: that field is what the search reads, so the name stands once. The designer gets them as `search_columns` in the answer of `shared_component` / `list_form_fields` and types none itself. A new column goes into that one list, with a `case` in `pg_sw_list_search_record_sql()` and a label.

## What does one switch write?
- That name alone (`_swSearchNamesSwitched()` in `style_designer.src.js`), on the list's settings as the server has them now. Every other name of `search_fields` stays, also one the screen has no switch for. Names are compared trimmed and without regard to case.
- Turning "Search box" off keeps the names; the server reads them only while the search is on.
- The symptom (#19765, #19823): the choices were the form's fields only, and a change wrote the list again from the switches on the screen, so the reference code could not be chosen and was gone from a list that had it.

## For whom does the search read the record's columns?
- All of them for staff (role above User), for whoever may edit the form's folder, and on a page in a private folder: the staff lists (`pg_sw_list_search_allowed()`).
- For any other visitor only what the list's rows show; the reference code also counts as shown when the row's link carries it, which a readable address does not (`pg_sw_list_search_shown()`). A name left out is skipped, as an unknown one is. The line under the switches says so.
- A form's own field is searched for everybody once it is switched on, shown or not: the site owner chooses it field by field.
- A new column follows the same rule without more code: it is allowed by its token name.

## Where is it tested?
- `tests/form_list_search_choices_test.php`: the choices, the rule for visitors, the switch (run under Node) and the wiring.

Related: [[form-list-search-record-columns]], [[form-list-viewer-filter]]
