---
name: signature-list-filter
description: A list filter on a signature field asks whether the record is signed, by its file's name, in the designed widget and the classic Form List View; where each keeps the rule, search, sort
module: widgets
---

## How does a list's filter compare a signature field?
- By the name of the signature's file, as a file upload field is compared: "is not equal to" with an empty value lists the signed records, "is equal to" with an empty value the unsigned ones.
- `form_data.data` of a signature is always empty. Before (#18863) the filter read that column, so "is not equal to" an empty value listed nothing and "is equal to" listed the signed records too.
- The designed list's rule is in two places that change together: `pg_sw_form_list_filter_sql()` (`includes/fn/widgets.php`) and its copy `pg_record_file_filter_sql()` (`includes/record_files.php`), which decides whether a record's file opens.

## Where does the classic Form List View keep it?
- In each file that builds SQL from the view's fields, as `in_array($type, array('file upload', 'signature'), true)`: `get_form_list_view.php` (two filters, search, advanced search, three sorts, the printed value), `get_form_view_directory_screen_content.php`, the feed in `get_page.php`, `get_sitemap_info.php`, `update_search_index.php`. Before, only the printed value knew the signature.
- `pg_record_file_classic_filter_sql()` (`includes/record_files.php`) is the copy that decides whether a record's file opens: a record's file opens through the list when the list shows the record.

## What counts as not signed?
- A record whose signature's file was deleted (no `files` row), an unsigned one, and a record sent before the form had the field (no `form_data` row). Both lists print nothing for these three either ([[signature-in-record-widget]]).

## What do the other operators answer?
- What they answer for a file upload field, over a generated file name (`signature_<record>_<field>_….png`): "contains" finds a part of that name, the size operators and the date values compare the name as text. None of them reads the date of signing or the typed name; only the two questions with an empty value are of use.

## Do search and sort read a signature?
- The designed list: no, as for a file upload: its search finds nothing by the file's name, and sorting by the field does not bring the signed records together.
- The classic list: yes, as for a file upload: search and advanced search find a part of the file's name, and sorting by the field puts the unsigned records together, first in ascending order.

## When does the signature's file open for a visitor?
- As an upload's does ([[designer-form-uploads-for-readers]]): only when the widget on the page, or the classic list, shows the record after its filters.

## Where are the tests?
- The classic list: `tests/classic_form_list_signature_test.php` (every file above) and `tests/record_files_test.php` (the copy).
- The designed list: `tests/signature_list_filter_test.php` (the builder, every operator beside a file upload) and `tests/record_files_test.php` (the copy, and that both name the same types).

Related: docs/memory/designer/form-list-filters-fail-closed.md, docs/memory/designer/signature-in-record-widget.md, docs/memory/designer/designer-form-uploads-for-readers.md
