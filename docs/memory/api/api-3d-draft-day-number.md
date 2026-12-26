---
name: api-3d-draft-day-number
description: The day's number of 3D drafts over the API: how many are left (left_today), the refusal at the limit with its number and moment, the Site Log line that names the application
module: drawing_3d
---

## What does a draft's answer say of the day's number?
- `POST /files/drawings/3d-drafts` answers `left_today`: how many drafts are left today, `null` where the drawing service never told a number.

Related: docs/memory/api/api-3d-drawings.md, docs/memory/platform/drawing-3d-refusals.md
