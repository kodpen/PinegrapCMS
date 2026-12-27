---
name: form-list-view-search-cost
description: What a classic Form List View's search costs on a blog with 30,000 posts: the count and the rows carry the same search, a count of 0 leaves the rows out, why the two are not made one
---

## What does a search read?
- `get_form_list_view.php` asks two queries with the same condition: the count of all records, then the rows of the page. The search is a `LIKE` over every field of every record, so each of them reads the whole form.
- With a count of 0 the rows are not asked for: with nothing to find, their `LIMIT` never ended the reading early.

## What did it bring?
- 30,000 posts of 17 fields, a word no post has, median of three: 2.9 to 1.5 s on MariaDB 10.11, 3.0 to 1.7 s on MySQL 8.4. A search that finds something takes as long as before (0.7 and 1.5 s).

## Why are the two not one query?
- The count joins only the tables its condition names, the rows add those of the shown fields and of the order. Reading the rows first would save the count only on a first page that is not full, and a page number past the end is set back by the count before the rows are read.

Test: `tests/form_list_nothing_counted_test.php`.

Related: docs/memory/designer/classic-form-list-search-fields.md, docs/memory/ui/form-list-view-page-order.md
