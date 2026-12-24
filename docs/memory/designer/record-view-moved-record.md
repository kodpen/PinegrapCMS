---
name: record-view-moved-record
description: A record whose record view no longer shows it (an article moved to another section's page) is sent on to the live page of the same form that does (302), instead of 404 (#19424)
---

## What does the old address of a moved record answer?
- A designed record page whose filters keep a record out looks for another live record page of the same form whose filters show it and answers 302 to it. None: 404 as before.

Related: docs/memory/designer/record-view-filters.md, docs/memory/platform/record-rename-address.md
