---
name: record-import-engine
description: Correcting existing submitted forms and collection records from a second file (includes/fn/record_import.php): the preview that writes nothing, the write of what was confirmed, the restore file
---

## What is it for?
- A timing company sends a corrected results file an hour after the race, a school a corrected class list. Import Submitted Forms only adds, so 1,200 records were deleted by hand and imported again, and their addresses and comments went with them.
- Owner (2026-12-24): existing records are corrected from a file, with a preview before the write and a way to undo it.

## What binds it?
- The person picks the field that names a record, or the reference code of the site's own export.
- Nothing is deleted. An empty cell changes nothing and a new line adds nothing unless the caller asked for it.
- The rights and the checks are the edit screen's, record by record.
- A record changed on the site between the preview and the write is skipped and named.
- The restore file is made before the first write; without it nothing is written.

Related: docs/memory/ui/submitted-form-import-export.md, docs/memory/designer/collection-revisions.md
