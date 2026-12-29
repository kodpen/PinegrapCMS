---
name: api-every-answer-walk
description: Every route of the external API called by a program on a filled sandbox and its answer held against its own declaration (2026-12-29): how the walk is done again, what it mended, what is left
---

## How is every answer held against its declaration?
- `tools/check_api_answers.php` (`api-answer-check.md`) calls each GET route once with the first record. This walk goes further on a filled sandbox: an id that does not exist, `limit`, the last page, each filter and sort, `?fields=`, the document's own example bodies, the rehearsal (`X-Dry-Run`), a create, read, update, delete round, and the MCP tools beside the routes.

Related: docs/memory/api/api-answer-check.md, docs/memory/api/api-openapi-declarations.md, docs/memory/api/api-change-rules.md
