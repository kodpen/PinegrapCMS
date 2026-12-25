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

## For whom is a name searched?
- A list searches a record's own columns only where it shows them. One pure function decides, `pg_sw_list_search_reads()`: a column is read when the rows show it to every visitor (the reference code also when the row's link carries it, which a readable address does not), or when the visitor may edit the form's records (`pg_sw_can_edit_submitted_forms()`, which the classic list asks too: [[classic-form-list-search-record-columns]]).
- A page in a private folder is no reason: who may open a page is not who may know the sender (architect, 2026-12-24).
- A part of the row that a condition may leave out does not count as shown (`pg_sw_list_search_row_tokens()`).
- A form's field marked office use only is searched only for those who may edit the records, shown or not. Any other field that is switched on is searched for everybody, also where the list does not show it: a wanted, common use, said under the switches.
- A name left out counts as never named: no word to the visitor, the same count and pages.
- Outside this rule: the filters set in the designer and those read from the address ([[form-list-url-filters]]).

## Where is it tested?
- `tests/form_list_search_choices_test.php`: the choices, the rule for visitors and editors, what counts as shown, the switch (run under Node) and the wiring.

Related: [[form-list-search-record-columns]], [[form-list-viewer-filter]]
