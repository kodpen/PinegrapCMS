---
name: page-number-in-request
description: A root script that is given a page's number (or another record's) in the request answers for it only when the visitor may open it, otherwise "not found"; which scripts read one and what each does
---

## What does a script do with a page number from the request?
- It names the page (address, title, text) only to a visitor who may open that page. Everything else gets one "not found" answer.
- The check is the page's own reader of a visitor's access, never a second copy of it.

Related: docs/memory/platform/folder-access-readers-hunt.md
