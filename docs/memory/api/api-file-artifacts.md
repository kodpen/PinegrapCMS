---
name: api-file-artifacts
description: Artifacts over the files API and MCP: the two filters of GET /files, the fields a file answers, the link that opens the Artifact Canvas, how both assistants find a person's artifacts
---

## How does the API find what was made in the Artifact Canvas?
- `GET /files` takes `artifact` and `artifact_kind`; a file answers whether it is an artifact and of what kind.

Related: docs/memory/ui/explorer-artifacts-list.md
