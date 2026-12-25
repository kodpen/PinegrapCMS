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

## What stays an id?
- What the pick list would not offer the reader either: a disabled or binned product; a page in an archived or binned folder, or one the reader has no view access to.
- A name two offered products share has the id after it, "Shirt (12)", as in the pick list.

## What does it cost?
- `pg_reference_labels($kind, $ids)` (`includes/fn/reference_labels.php`): one query for the ids, one for others of the same names, kept for the request, a refused id too.
- A caller with a list hands it over first with `pg_reference_labels_prepare()`: the Submitted Forms answer columns, each batch, and a form's Summary.
- A feed names one record at a time: two queries for each different product or page, at most 50 records.

Tests: `tests/reference_labels_test.php`.
