---
name: import-design-packet-reconnect
description: Import My Site after a page larger than max_allowed_packet: reconnect, report it as too large, go on (#16704)
---

## What does a page larger than `max_allowed_packet` give now?
- The INSERT fails with 1153 and the server closes the connection, so the next `db()` answered 2006 "server has gone away" and the import still ended on "Query failed." (#16704).
- `import_design_after_failed_save()` runs right after a failed INSERT, before the cleanup: `import_design_save_failure($errno)` says 1153, 2006, 2013 or no number means the connection may be gone, and `db_connect()` pings it and opens a new one (the time zone is set again). A strict-mode error or lock timeout leaves the connection as it is.
- The item is skipped with reason `packet` ("could not be saved: too large for the database"); the cleanup, the items after it and `update_imported_items()` run. Seen on MariaDB with a 1 MB packet and a 2 MB page. Tests: `tests/import_design_hunt_test.php`.

