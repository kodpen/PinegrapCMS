---
name: mysql-updated-site-trial
description: "A site updated from an older release read side by side on MySQL 8.0, MySQL 8.4 and MariaDB (2026-12-28): the update, API, panel, website, assistant's tools and an order; no difference but ties"
---

## What was compared?
- The same data on MySQL 8.0.46 and 8.4.10 (their default strict mode) and MariaDB 10.11, PHP 8.6: a filled 2026.4.10 updated to 2026.11.0, with the ERP and the Workspace on.

## Does an update from an older release stand on MySQL?
- Yes, on both: 2026.3.1, 2026.4.6 and 2026.4.10, whole and killed up to 15 times, end with a new site's schema and the same data. The steps run again from 2026.4.10, 2026.4.6, 2026.3.7 and 2026.1 change nothing. (confirmed 1, 2026-12-28)

## Do the servers answer alike?
- API: 4,408 calls, every reading route with each of its filters and sorts: no 500, the same answers. 72 refusals on both came from the application being Pinegrap AI's.
- Panel: 795 addresses against MariaDB, 1,200 between the two MySQL servers. Website: 541 addresses against MariaDB, site search on 8.0 and 8.4.
- The assistant's reading tools: 2,956 calls with each kind and filter.
- No statement failed on MySQL (`events_statements_summary_by_digest`, `sum_errors`). A syntax error is not in that table: read `events_errors_summary_global_by_error` (ER_PARSE_ERROR) too.

## What differs?
- Rows with the same sort value, where a short list has no last key: groups of one name, a product group's `product_ids`, products of one name in an assistant's search. No list read page by page is among them: each of those read ends on a unique key.

## What was walked by hand on 8.0?
- An order from the product to the receipt, paid, invoiced for the same total and marked shipped; a message, a task and the palette's search in the Workspace; the Site keeper's set-up, permission and running screen, a duty paused.

## What was not tried?
- A run of the Site keeper (the stand-in writes no plan; the allowed plan was put in by the software's own functions), the website walk on 8.4 to its end, MySQL 5.7, a large shop.
- Real mail, payment, carrier and model services.

Related: docs/memory/platform/website-mysql8-trial.md, docs/memory/data/sql-mysql8-reserved-words.md
