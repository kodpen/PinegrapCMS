---
name: form-request-source-index
description: Why ws_mail_conversations has no index on source_id and source: the Submitted Forms list measured on MariaDB and MySQL, the 20 ms condition not met [decision]
module: form_reply
---

## Is there an index on a support request's `source_id`?
- No, and it need not be measured again. Owner (2026-12-25): added only if the Submitted Forms list comes under 20 ms on both servers with 100,000 submissions and 100,000 requests. MySQL 8.0 gave 57 ms at best (#20510); the architect kept the condition (2026-12-25).

## What was measured?
- The panel's own queries on 100,000 submissions (4,439 in the list's default month), 100,000 requests, 60,000 comments, 170,000 mails. Median ms, before / with the index (`source_id`, `source`) and the rewritten query, by the share of requests a form opened:

| | MariaDB 10.11, 10 % | MySQL 8.0, 10 % | MariaDB, 100 % | MySQL, 100 % |
|---|---|---|---|---|
| Submitted Forms list | 29 / 6 | 96 / 57 | 95 / 7 | 195 / 77 |
| "Not answered", a page | 69 / 32 | 123 / 62 | 216 / 46 | 332 / 83 |
| Dashboard's Reply row | 26 / 1.6 | 38 / 2.5 | 105 / 2.5 | 141 / 2.6 |
| Older submissions, count | 373 / 546 | 872 / 1,024 | 522 / 883 | 995 / 1,446 |

- Adding the index took 0.06 to 0.2 s.

## Why does the list stay slow on MySQL?
- The sort (`last_modified_timestamp` desc, `id` asc) needs a filesort, and MySQL works out every selected column, subqueries included, for all rows of the month before it cuts to 101. MariaDB works them out for the rows it keeps.
- With no "Answered" column at all the list takes about 24 ms there, its floor; with the comments' part alone 44 ms. So no index on the request can meet the 20 ms mark.
- "Answered" read for the page's 101 ids in a query of its own took 1.7 ms with the index, so about 25 ms in all.

## Why is the rewritten query not shipped?
- MySQL gains little from the index with the query as it is (`pg_form_request_word_sql()`): it still gathers every request into the derived table. The query has to ask by `request.source_id = forms.id`, without the derived table; its text is in #20510.
- It needs the index: without it each submission then reads every conversation, about 20 ms apiece.
- Column order: (`source_id`, `source`). With `source` first MariaDB kept gathering all requests for the query as it is, slower than no index when every request came from a form.

## Which of these queries is the slowest?
- The count of older submissions not answered on the dashboard's Next up card, not on the list's screen (`pg_older_forms_line()`, `includes/fn/older_waiting.php`): 373 ms on MariaDB, 872 ms on MySQL without the index. A later speed hunt here looks there first. It reads nearly every submission and gets slower by the rewritten query on both servers.

Related: docs/memory/data/form-answer-both-places.md
