---
name: audit-log-export-whole
description: Audit trail Export CSV and Export to Excel: the file is sent only once every line was read, a failed read gives an error page and no file, and the trail's export line is written after that
module: audit_view
---

## What does Export CSV do when a read of the trail fails?
- No file is sent: the person gets the error page "The export file could not be created. Please try again." (500, or the busy page when the connection is lost). Export to Excel answers the same.
- The trail's own `export` line is written only once the file is whole, so a failed export leaves none; before, it was written first.
- Before, a slice of 1,000 lines the database did not finish (`db_q()` gives `false`) was taken for the end of the trail: the file ended there and looked complete (#18691).

Related: docs/memory/core/audit-trail-screen.md, docs/memory/ui/list-view-export-action.md
