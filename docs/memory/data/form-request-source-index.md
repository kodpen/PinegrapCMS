---
name: form-request-source-index
description: Why ws_mail_conversations has no index on source_id and source: the Submitted Forms list measured on MariaDB and MySQL, the 20 ms condition not met [decision]
module: form_reply
---

## Is there an index on a support request's `source_id`?
- No. Owner (2026-12-25): added only if the measurement holds, the Submitted Forms list under 20 ms on both servers with 100,000 submissions and 100,000 requests. MySQL 8.0 gave 57 ms at best, so no step was written (#20510).

## What was measured?
- The panel's own queries, 4,439 submissions in the list's default month, one request in ten from a form; median ms, before / with (`source_id`, `source`) and the rewritten query.

| | MariaDB 10.11 | MySQL 8.0 |
|---|---|---|
| Submitted Forms list | 29 / 6 | 96 / 57 |
| "Not answered", a page | 69 / 32 | 123 / 62 |
| Dashboard's Reply row | 26 / 1.6 | 38 / 2.5 |
| Older submissions, count | 373 / 546 | 872 / 1,024 |

- Adding the index took 0.06 to 0.2 s.

## Why does the list stay slow on MySQL?
- The sort (`last_modified_timestamp` desc, `id` asc) needs a filesort, and MySQL works out every selected column, subqueries included, for all rows of the month before it cuts to 101. MariaDB works them out for the rows it keeps.
- With no "Answered" column at all the list takes 23 ms there; with the comments' part alone 44 ms. No index on the request brings it under 20 ms.
- "Answered" read for the page's 101 ids in a query of its own took 1.7 ms with the index, so about 25 ms in all.

## What must whoever adds it later know?
- MySQL gains little from the index with the query as it is (`pg_form_request_word_sql()`): it still gathers every request into the derived table. The query has to ask by `request.source_id = forms.id`, without the derived table; its text is in #20510.
- That query must not ship without the index: each submission then reads every conversation, about 20 ms apiece.
- Column order: (`source_id`, `source`). With `source` first MariaDB kept gathering all requests for the query as it is, slower than no index when every request came from a form.
- The older submissions' count reads nearly every submission and gets slower by the rewritten query on both servers.

Related: docs/memory/data/form-answer-both-places.md
