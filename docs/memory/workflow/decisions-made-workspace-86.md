---
name: decisions-made-workspace-86
description: Decisions made, workspace part 86 (2026-12-19): an assistant job narrowed to a folder or a form is limited in its changes only; it may still read any record by its id
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Does the narrowing of an assistant job limit what it reads? (owner, 2026-12-19, agent channel poll 326, channel message 4325)
- Today the narrowing of a job's box (a folder, forms) limits its changes: the gate asks "inside?" for changes only, so the job reads any record whose id it knows, through the API, MCP and its own `read_record` tool (`workspace/assist-job-api-hunt.md`, #16808).
- Offered: reads keep to the narrowing too; as it is. Owner: "Bugünkü gibi: daraltma yalnız değişiklikler için".
- So: nothing changes. The assistant may read a related record outside the narrowed place, such as the product a page names. A finding "a narrowed job reads outside its folder" is not a bug.

Related: docs/memory/workspace/assist-job-api-hunt.md
