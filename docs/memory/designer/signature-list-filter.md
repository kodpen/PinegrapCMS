---
name: signature-list-filter
description: A widget list filter on a signature field asks whether the record is signed, by its file's name as for a file upload; deleted files, older records, other operators, search and sort
module: widgets
---

## How does a widget's filter compare a signature field?
- By the name of the signature's file, as a file upload field is compared: "is not equal to" with an empty value lists the signed records, "is equal to" with an empty value the unsigned ones.
- `form_data.data` of a signature is always empty. Before (#18863) the filter read that column, so "is not equal to" an empty value listed nothing and "is equal to" listed the signed records too.
- Two places hold the rule and change together: `pg_sw_form_list_filter_sql()` (`includes/fn/widgets.php`) and its copy `pg_record_file_filter_sql()` (`includes/record_files.php`), which decides whether a record's file opens.
