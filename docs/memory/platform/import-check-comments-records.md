---
name: import-check-comments-records
description: Import from another platform: which comments, records and files the check counts as "Will be skipped", how it knows a comment's post, and which refusals only the run can know
module: importers
---

## Which comments and records does the check count as "Will be skipped"?
- Those the run does not write, by the one function per kind that the check and the writer both ask (`pg_import_precheck_comment()`, `pg_import_precheck_record()`).
