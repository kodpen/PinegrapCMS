---
name: bell-record-opened-reads
description: Opening a record's own screen reads its bell rows for the person who opened it (pg_notification_record_opened()); which screen serves which record kind, and what reads nothing
module: notification_records
---

## When does opening a record read its bell rows?
- When its own panel screen is drawn for a person who may open it: that person's rows of the record, by the kinds of `pg_notification_record_kinds()`.

Related: docs/memory/ui/bell-read-rule.md, docs/memory/ui/bell-row-deleted-record.md
