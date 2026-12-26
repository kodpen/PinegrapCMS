---
name: form-list-search-reference-titles
description: A form data list's search box finds a record by the title of the record its Reference field names (a lot by its maker), and which titles a visitor may search by
module: widgets_list_search
---

## Does the search box find a record by the name its Reference field prints?
- Yes, when that field is among the list's searchable fields (`pg_sw_list_search_reference_sql()`, #20570): a lot by its maker's name, an enquiry by the work's title. Before, only the stored reference code was read, so the name printed on every row found nothing.
- The title is the other form's title field (`rss_field` `title`, not office use only) of a complete record, reached by its reference code or its address name.

## Which titles may a visitor search by?
- Those the page would print for them, the rule of `pg_reference_told_names()`: whoever may edit the other form's records searches all, anybody else those its record views show them (`pg_reference_shown_sql()`). A held-back title finds nothing.

## What is not followed?
- Several codes joined by commas in one text box; a multiple pick list keeps a row a code and is. Product and page fields.

## What does it cost?
- The titles are read first and the answers found by code on the index of `form_data.data`. 50,000 records: 81 ms (82 before), 147 ms when all are found.

Tests: `tests/form_list_search_reference_titles_test.php`. Related: docs/memory/designer/form-list-search-record-columns.md, docs/memory/designer/reference-choices-for-visitors.md
