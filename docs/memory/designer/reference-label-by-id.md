---
name: reference-label-by-id
description: How the name of a stored product or page answer is read (Submitted Forms, a form's Summary, feed categories, articleSection): by its id, so also beyond the newest 500; what stays an id
module: reference_labels
---

## Where does the name of a stored product or page come from?
- `pg_sw_feed_reference_label()` reads it by the stored id. Before (#19646) it looked in the choices a pick list offers, which hold the newest 500, so in a shop with more an older product's answer stood as its id.
- The pick lists themselves still offer the newest 500.

## Is an answer older than the newest 500 taken?
- Yes, wherever it is written: a choice the list leaves out is asked for by itself, by the rule of the side that writes (`reference-choices-for-visitors.md`, "Which side is each caller on?").
- The staff's side is `pg_coll_choices_asked($kind, $asked)`: the list and the older ones the value names, one query for all values of a field (`pg_coll_choices_named()`). Add / Edit Submitted Form draws and checks with it, the external API's create and update (`api_form_answer_choices()`, `api_form_kind_answers()`), MCP through the API, a submission the Workspace assistant makes, and a change proposed to one (`pg_coll_choice_answer_refusal()`: every pick, and an answer nobody changed passes).
- The rows of a record: `pg_coll_rows_spec_asked()` for staff, `pg_reference_visitor_rows_spec()` for a visitor, once a field for all rows. The write (`pg_coll_rows_screen_write()`) is told whose save it is: checked again by the staff's list, a visitor's rows passed the check and were not written.
- An older one of the same name as a listed one has its code after it.
- Imports: Import Submitted Forms and a table's import ask by code (`pg_submitted_form_import_choice_code()`) and store it as the record has it; the WordPress and collection import looks the names the list lacks up by title (`pg_import_record_named()`).
- Refused as before: a deleted, incomplete or binned one, a code in other letter case (but in an import), several codes in a field of one.
- Symptom (#20456): "Please choose one of the listed items for …" on the API and in a row, in a shop or a directory of more than 500 records.

## What stays an id?
- What the pick list would not offer the reader either: a disabled or binned product; a page in an archived or binned folder, or one the reader has no view access to.
- A name two offered products share has the id after it, "Shirt (12)", as in the pick list.

## What does it cost?
- `pg_reference_labels($kind, $ids)` (`includes/fn/reference_labels.php`): one query for the ids, one for others of the same names, kept for the request, a refused id too.
- A caller with a list hands it over first with `pg_reference_labels_prepare()`: the Submitted Forms answer columns, each batch, and a form's Summary.
- A feed names one record at a time: two queries for each different product or page, at most 50 records.

Tests: `tests/reference_labels_test.php`, `tests/older_choices_test.php`.
