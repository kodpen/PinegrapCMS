---
name: form-list-search-rows
description: A form data list's search finds a record by the titles of its Record rows (an ingredient of a recipe), never by the rows' codes; translated pages, speed
module: widgets_list_search
---

## Does the search box find a record by what stands in one of its rows?
- Yes, when the Record rows field is among the list's searchable fields (`pg_sw_list_search_rows_sql()`, #20685): by the title field of the rows' form (`rss_field` `title`, not office use only). Before, only the stored codes were read: a word found nothing, a short one a record by chance.
- The codes are not read as text any more (`pg_sw_list_search_text_ids()`).
- A row is told by the record it stands in, so it needs no record page of its own, unlike a reference's title ([[form-list-search-reference-titles]]).
- On a page in another language, with "translate records" on, the rows' translated titles count too.

## What does it cost?
- The rows are found by SQL, the lists of codes are read once a request and taken apart in PHP: 80 ms for 3,000 records with 30,000 rows, against 800 ms in SQL. Each further typed word adds about 80 ms.

## What is not searched?
- The rows' other fields. The site search reads all the page shows of them (`site-search-record-rows.md`).

Tests: `tests/form_list_search_rows_test.php`.
