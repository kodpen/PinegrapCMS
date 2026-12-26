---
name: form-list-sort-reference
description: A form data list sorted by a Reference field sorts by the title of the record named, not by its stored code; who is told a title, several codes, speed
module: widgets, widgets_list_search, place_list
---

## How does a list sort by a Reference field?
- By the title the page prints (`rss_field = title` of the form pointed at). It sorted by the stored reference code before: a catalogue of lots set to "Artist, ascending" came in no order anybody could read.
- `pg_sw_form_list_field_order()` takes `pg_sw_list_sort_reference()` as its last argument, from the list (`$_resolve_order`) and its twin `pg_place_list_order()`. It joins `pg_sw_list_reference_titles_sql()` (code or address name => title, one row a code).
- Check box, multiple pick list: the titles joined in the order chosen. Text box with several codes: the first one's.
- A target form without a title field: the code, as before. Product and page fields still sort by their stored id.
- The title is the record's own; a translated page keeps that order.

## Does the order tell a title kept back?
- No: only titles the visitor is told (`pg_reference_shown_sql()`, an editor of that form all) are read, as the search does ([[form-list-search-reference-titles]]). Others sort as empty, first in ascending order.

## Speed?
- 50,000 records, 200 titles: 132 ms, 82 ms by the code. Both sides of the join are cut to 240 characters; without that no key is used and it takes about 800 ms.

Test: `tests/form_list_sort_reference_title_test.php`.
