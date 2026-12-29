---
name: columns-ahead-orders-comments
description: Columns of 2026.11.0 on orders, order reports, form list views and the table form_old_file, added before their readers (none waits any more); a dropped job, what the steps cost on a big site
---

## Which columns and which table are there before the code that reads them?
- None (searched 2026-12-28 on `development`): `orders.erp_invoiced_outside` (poll 444), the table `form_old_file` (poll 458), the levels of Order Reports as VARCHAR(32) with `offer` and `payment_driver` (poll 465) and the standard fields of a form list view as VARCHAR(40) with the order by stars (poll 468) each have a writer and a reader.

## What does a job that is dropped take out?
- Its column or table leaves the open version's step, its call, the `CREATE TABLE` that holds it too (`open-version-creates-last-shape.md`), `baseline.sql` and, a table, `get_tables()` (`install/index.php`) before the release: a released version's schema stays (`released-vs-open-version.md`).

## Why do the three columns of `orders` not share one ALTER?
- Where the server adds a column in place they take no time; elsewhere the helpers copy the table for each column, and a step pauses between two copies (`migration-long-steps.md`). Each step stands alone, so a dropped job takes out its own.

## What do the steps cost on a big site?
- Sandbox, 120,000 orders and 120,000 comments (MariaDB 10.11, MySQL 8.0 and 5.7). InnoDB on MariaDB and MySQL 8.0: a column of `orders` under 0.1 s, the comments with their fill 1 to 2.5 s. MyISAM, and InnoDB on MySQL 5.7: 2 to 6 s for each copy of `orders`, about 2 s for the comments.
- `orders` as InnoDB stays under the row limit with the new columns: some 6,020 of 8,126 bytes on MySQL 8.0 (`data/table-engines-and-row-size.md`).

Related: docs/memory/workflow/decisions-made-schema-98.md, docs/memory/workflow/decisions-made-schema-99.md, docs/memory/release/how-to-add-migration.md, docs/memory/data/comments-table.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
