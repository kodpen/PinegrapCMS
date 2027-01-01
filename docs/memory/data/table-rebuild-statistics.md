---
name: table-rebuild-statistics
description: On MariaDB an ALTER TABLE that copies a table leaves it without statistics, so a query may read it whole although an index fits; which places that rebuild a table read them anew
module: db_maintenance, innodb, exact_columns, visitor_retention, visitor_partitions
---

## Why is a table slow after it was rebuilt?
- On MariaDB an `ALTER TABLE` that copies the table leaves it without a row in `mysql.innodb_index_stats`. The server counts again only after a tenth of the rows changed or a restart; until then a query may read the table whole although an index fits (`order_items`, 240,000 rows: 1.3 s instead of 0.28 s, #24153).
- The update reads the statistics of every table anew at its end: `install_refresh_statistics()` (PR #24136).

Related: docs/memory/ui/large-shop-new-year-hunt.md, docs/memory/data/innodb-conversion-marker.md, docs/memory/visitors/visitor-monthly-partitions.md
