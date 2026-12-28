---
name: submitted-forms-large-site
description: Submitted Forms on a site with very many comments and answers: how "Answered" finds a submission's newest comment, how the search box reads the answers, figures on MariaDB and MySQL
module: form_reply, submitted_form_list
---

## Why does "Answered" name an index?
- `pg_form_answered_sql()` reads `comments … FORCE INDEX (item_id)` (#21509). A comment on a page has `item_id` 0, so where nearly all comments are on pages both servers take that index for worthless. They walked the site's comments backwards by date for each submission without one, on the list, its "Not answered" filter, the quick edit row and the external API.
- Without the hint, whatever the ORDER BY, MySQL 8.4 goes on to the index on `published`, and with that kept out to the whole table. Only the named index is quick there.
- The index is in every install (both dumps); a hint on a missing index fails the whole query, so it is never dropped.

## What does it save?
- A page of 101 rows, 100,000 submissions, 20,000 comments on pages, none on a submission: MariaDB 10.11.20 1,985 to 30 ms, MySQL 8.4.13 2,220 to 29 ms (confirmed 2, 2026-12-26). With a third of the comments on submissions it was quick before and is the same: 33 to 37 ms.
- One submission with 2,000 comments: 7 to 3 ms on MariaDB, 9 to 3 ms on MySQL.

## How does the search box read the answers?
- Each answer by itself: an `in` column of `pg_list_search_where()`, `EXISTS` on `form_data`; the titles of referenced records and a reference field's own box the same way. No joined text, so no server limit cuts it. A phone number is asked of the short answers a second time, by its digits (`phone-search-places.md`).
- Before (#21479) it joined them with `GROUP_CONCAT()`. MySQL 8 refuses `SET SESSION group_concat_max_len = GREATEST(…)` (error 1232), silently, so what stood after the first 1,024 bytes of the answers was not found. A value for `SET` is a number, or `CAST(… AS UNSIGNED)`.
- What it finds is otherwise the same: every word in any answer, the site's alphabet, the Turkish dots, `!word`. The joined text had a line break between two answers, so a phrase over two of them was not found before either.

## Why `<=>` and not `=`?
- MariaDB turns an `EXISTS` on a plain `=`, and an `IN`, into one read of every answer of the site. The next page of a search with many hits then took 1.0 s instead of 0.02 s. `<=>` stays with the row and uses the same index.
- 20,000 submissions with 13 answers each, the count, before / after: MariaDB 2.2 / 1.4 s for a rare word, 1.6 / 1.0 s for one in a third of them; MySQL 2.3 / 1.6 s and 1.7 / 1.1 s. `IN` took 1.1 and 1.3 s for the rare word.

Test: `tests/submitted_form_list_answer_search_test.php`, `tests/form_reply_test.php`.

Related: docs/memory/ui/submitted-forms-answered-filter.md, docs/memory/data/form-reply-helpers.md, docs/memory/ui/panel-lists-measured-large.md
