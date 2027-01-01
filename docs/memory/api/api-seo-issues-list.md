---
name: api-seo-issues-list
description: GET /seo/issues holds what the panel counts: the stored structure and link rows, then the title, description and other meta checks of each record; what entity_type record is
---

## What does the list leave out?
- The title and description findings of a page, product or group: the panel and the record's own `seo` block read them from `seo_analysis`, the list read `seo_issue` alone.
- `entity_type=record` was refused by the filter although rows carry it.

Related: api-seo-block-stale.md, visitors/seo-record-audit-rows.md
