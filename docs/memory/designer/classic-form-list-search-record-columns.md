---
name: classic-form-list-search-record-columns
description: For whom a classic Form List View's search, advanced search and browse read a record's own columns (reference code, submitter): where the list shows them, or for an editor of the records
module: form_list_filters
---

## For whom are a record's own columns searched?
- A form list's search reads a record's own columns only where the list shows them. Somebody who may edit the form's records searches them all.
- The designed list and the classic page ask the same function, `pg_sw_list_search_reads()` (`includes/fn/widgets_list_search.php`), so the two cannot drift.

Related: [[classic-form-list-search-fields]], [[form-list-search-choices]]
