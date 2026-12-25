---
name: classic-form-list-search-record-columns
description: For whom a classic Form List View's search and advanced search read a record's own columns (reference code, submitter): where the list shows them, or for an editor of the records
module: form_list_filters
---

## For whom are a record's own columns searched?
- A form list's search reads a record's own columns only where the list shows them. Somebody who may edit the form's records searches them all.
- The designed list and the classic page ask the same function, `pg_sw_list_search_reads()` (`includes/fn/widgets_list_search.php`), so the two cannot drift. On the classic page `pg_form_list_view_search_standard()` (`includes/fn/form_list_filters.php`, pure) hands it the names of the row layout.
- Both lists take "may edit the records" from `pg_sw_can_edit_submitted_forms()`: a manager or above, or a user with Manage Forms who may edit the form's folder. The designed list asks it through `pg_sw_list_visitor_edits()`, which says no in a preview.

## When does the classic list show a column?
- When its `^^name^^` stands in the layout this visitor is served, style and comments not told apart.
- The reference code also through `^^form_item_view^^`, unless the form's records have readable addresses: such a link holds no code.
- A name inside `{if …}…{endif}` does not count, as the condition may leave it out. In `[[…^^name^^…||…]]` the name the part asks for counts, the others do not.
- A name the form has a field for (`order_number`) shows that field, not the column.
- A page whose layout is a file of its own is still judged by its stored row layout.

## What follows the rule?
- The search box: with nothing left to read, the search leaves the list as it is.
- Advanced search: the tag of a column that is not read is taken out of the layout, never turned to a form field of that name. A value sent for it counts as not sent, for the count and the pages too.
- Browse lists fields of the form only, so it holds no such column. The order comes from the page's stored settings, on both kinds of list: none is read from the address.
- Every other field of the form is searched as [[classic-form-list-search-fields]] says, shown or not.

## Where is it tested?
- `tests/classic_form_list_search_record_columns_test.php`: the rule, the page's own search SQL and its reading of the advanced tags. `tests/form_list_search_choices_test.php`: the shared function and the designed list.

Related: [[classic-form-list-search-fields]], [[form-list-search-choices]]
