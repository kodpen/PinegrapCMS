---
name: table-rebuild-statistics
description: On MariaDB an ALTER TABLE that copies a table leaves it without statistics and queries read it whole; which statements lose them and which places read them anew (#24153)
module: db_maintenance, innodb, exact_columns, visitor_retention, visitor_partitions
---

## Why is a table slow after it was rebuilt?
- On MariaDB an `ALTER TABLE` that copies the table leaves it without a row in `mysql.innodb_index_stats`. The server counts again only after a tenth of the rows changed or a restart; until then a query may read the table whole although an index fits (`order_items`, 240,000 rows: My Account 1.3 s instead of 0.28 s).

## Who reads them anew?
- The update, for every InnoDB table, at its end: `install_refresh_statistics()` in `runner.php` (#24136).
- `pg_db_refresh_statistics($table)` in `db_maintenance.php`, for one table (#24170): after the conversion on the Database Engine screen, and after each table the installer brings to utf8mb4 (`pg_exact_columns_convert()`; a backup of the same version runs no update).
- A conversion the server finished after its request had gone: `pg_innodb_marker_settle()` when the Database Engine screen is opened, not beside a statement of 2 s or more.
- A new place that copies a table outside an update step calls `pg_db_refresh_statistics()` after it. A refusal goes to the PHP error log and is no failure of the conversion. A table not on InnoDB is left alone.

## Which statements lose them? (MariaDB 10.11.14, 2027-01-01)
| Statement | Statistics after it |
|---|---|
| `ENGINE=InnoDB` from MyISAM | gone |
| `MODIFY` to another character set | gone |
| `CONVERT TO` utf8mb3 to utf8mb4 | kept |
| `PARTITION BY`, `REMOVE PARTITIONING` | gone |
| `FORCE, ALGORITHM=INPLACE` ("Shrink now"), split or not | kept |
| `DROP PARTITION` | kept for the other months |
| `REORGANIZE PARTITION` with 30,000 rows | there, right within 11 s |
| `RENAME TABLE` | go with the table |

## Why is the visitors table left alone?
- The copy-and-rename move fills its copy with INSERTs: the server counts while it fills, and the rename keeps the figures. Tried from MyISAM and for the split, 150,000 visits.
- The split in place (`pg_visitor_partition_convert()`) loses them, but only an update step calls it.

## What does ANALYZE cost?
- 0.3 s for a million rows in 27 partitions, 0.4 s for 505 tables one by one. Beside a long SELECT or an open write on the same table it did not wait, and nothing waited behind it. It waits 2 s at most for a table another connection holds.

Not tried: MySQL, older MariaDB.

Related: docs/memory/ui/large-shop-new-year-hunt.md, docs/memory/data/innodb-conversion-marker.md, docs/memory/visitors/visitor-monthly-partitions.md
