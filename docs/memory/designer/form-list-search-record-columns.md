---
name: form-list-search-record-columns
description: Which columns of a record a form data list's search box reads beside the form's fields (reference code, number, sender, order number), and how a typed reference code is matched
module: widgets_list_search
---

## How are several words found?
- `pg_sw_list_search_conditions()`: the whole text in one column, or every word in any of them (two to eight words, `pg_product_search_words()`, as the shop's search). Records holding the text as typed come first, then the list's own order. A text in quotes is looked for whole.
- Before, "George Orwell" did not find an author written "Orwell, George", nor a title and its author typed together.

## Which columns of the record can a list's search box read?
- `search_fields` of a form data list names the form's own fields and, beside them, columns of the record: `reference_code`, `submitted_form_id`, `submitter_name`, `submitter`, `order_number` (`pg_sw_list_search_columns()`, `includes/fn/widgets_list_search.php`, loaded by the list's renderer with `require_once`). Before #19740 such a name was skipped, and staff could not find a request by the code the sender read out.
- A form's own field of that name wins, so a list saved earlier reads what it read before. A list that names none of them runs the same query as before.
- The condition is the search part of the query, so the viewer filter and the list's filters stay in front of it: a visitor finds no record the list would not show.
- In the form's own fields I, İ, ı and i are one letter, as in the shop's search: `ışık` finds `Işık` (`pg_list_search_text_sql()`).
- A Reference field is also found by its record's title: [[form-list-search-reference-titles]].
- The fields, the columns and the titles are one `UNION` of record ids: an `OR` beside the fields' `EXISTS` made the server read the fields again for every record (50,000 records: 1.1 to 1.8 s a query instead of 0.4 s).

## How is a typed reference code matched?
- The code is ten characters, 0-9 and A-Z. The typed text loses its blanks, hyphens, `.` `/` `#` `:` `_` and invisible marks, Arabic, Persian and full-width digits become 0-9, and i, ı, İ are I (`pg_sw_list_search_code()`).
- A whole code is compared (the column has a unique index). Four characters or more are looked for anywhere in the code, as the panel's Forms screen does; three only at its end; fewer never, as they stand in too many codes. A text with another letter is no code.
- A record's number is found whole only: 12 does not find 1284.

## How is a typed day matched?
- A date answer is stored as 2027-03-04. A whole day typed the way the page prints it also finds that (`pg_sw_list_search_day()`, #20432): the order is the page's own date format (`pg_sw_default_date_format('date')`), so 4/3/2027 is 4 March on a page with the day first and 3 April with the month first; a year typed first is year, month, day. `/`, `.` and `-` separate. It finds a date and time by its day too.
- A day without its year, a two-digit year and a month's name find nothing more. Before, the Hotel's enquiry search promised "date" and found only 2027-03-04.

## What is left out?
- The record's own dates (submitted, modified; the list's filters read them), counters and the newest comment.
- 0 and O, 1 and I are both in the codes and are not taken for each other.

## Which templates name the reference code?
- The staff lists of requests, bookings, orders and applications of the shipped templates whose record page shows the sender the code. The resident's own list has no search box.
- Not yet: the Forum template's two staff lists (#19765); `design_template_widget_map_test` names them, and fails for a new staff list without the code.

## Can the designer's "Searchable fields" offer the reference code?
- Yes, with the other columns: [[form-list-search-choices]], which also says for whom each is read.
