---
name: form-list-search-record-columns
description: Which columns of a record a form data list's search box reads beside the form's fields (reference code, number, sender, order number), and how a typed reference code is matched
---

## Which columns of the record can a list's search box read?
- `search_fields` of a form data list names the form's own fields and, beside them, columns of the record: `reference_code`, `submitted_form_id`, `submitter_name`, `submitter`, `order_number` (`pg_sw_list_search_columns()`, `includes/fn/widgets_list_search.php`).
- A form's own field of that name wins, so a list saved earlier reads what it read before. A list that names none of them runs the same query as before.
- The condition joins the search part of the query beside the fields' one, so the viewer filter and the list's filters stay in front of it: a visitor finds no record the list would not show.

## How is a typed reference code matched?
- The code is ten characters, 0-9 and A-Z. The typed text loses its blanks, hyphens and invisible marks, Arabic, Persian and full-width digits become 0-9, and i, ı, İ are I (`pg_sw_list_search_code()`).
- Four characters or more are looked for anywhere in the code, as the panel's Forms screen does; three only at its end; fewer never, as they stand in too many codes. A text with another letter is no code.
- A record's number is found whole only: 12 does not find 1284.

## What is left out?
- Dates (their order differs from country to country; the list's filters read them), counters and the newest comment.
- 0 and O, 1 and I are both in the codes and are not taken for each other.

## Which templates name the reference code?
- The staff lists of requests, bookings, orders and applications of the shipped templates whose record page shows the sender the code. The resident's own list has no search box.
