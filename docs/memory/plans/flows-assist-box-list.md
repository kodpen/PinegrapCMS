---
name: flows-assist-box-list
description: Plan flows-assist-box: how the "Complete with an assistant" box walks a list (AB4): record sources, filters, the cursor, skipping a record that has not changed
---

## How is a list walked? (AB4)
- Sources of Phase 1: a custom form's submitted records (a blog is one) and pages. The source registry is a function returning, per source, its label, change type, how to list, title and readable fields, so later steps add rows (products, comments).
- Filters: "Review date has come" (`content_review`), "Not looked at for N days" (default 30, by this box's own items), "Changed since the last look".
- Order: by record id. "Continue where it left off" starts after the last job's `cursor_to` and begins again at the start when the end is reached.
- "Skip what has not changed": the item's `content_hash` (sha1 of the readable fields) equals this box's last look at the record and that look ended `nothing`, `applied` or `rejected`: the item is `skipped` with no call to the assistant.
