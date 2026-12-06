---
name: designer-status-bar
description: Page Design Studio status bar under the bottom panel: the selection's path, "Saved 19 hours ago by admin", Help, Validate and its result, the Console's "2 errors"
---

## What does the status bar show?
- 24 px: the selection's path; "Saved 19 hours ago by admin" (`lang('Saved {var:1} by {var:2}')` in `designer_screen.php`; after an AJAX save the date and the user with the same words); Help with its word (`#sd-status-shortcuts`, the first tour's last stop); Validate. While the canvas page has errors "2 errors" stands in red before Help (`designer-console-count.md`).
- Validate shows its result in its place: "Validate" until the first check has run, then "Valid", "1 problem" or "N problems" (`updateValidationChip(ran)`; `scheduleValidation()` passes `true`).
- The design Settings summary shows the saved line as it stands, no longer behind "Last saved:".

Related: docs/memory/designer/designer-bottom-panel-heads.md, docs/memory/designer/designer-console-count.md
