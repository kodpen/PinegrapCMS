---
name: design-proposal-walk
description: A design proposal tried on a sandbox before 2026.11.0, editor, Workspace card and MCP client, and what it fixed; {path} addresses in the check after a proposal
module: designer_ai_check
---

## Why did the check say a picture that exists "is not there"?
- The check after a proposal (`studio-assistant-check.md`) looked `{path}name.jpg` up as it stands, a name no file has. Every picture and link kept with `{path}` read so, on the card and to the assistant, which was told to mend a good one.
- Now `pg_design_ai_check_address()` fills `{path}` and `{software_directory}`, in any letter case, as the page fills them last (`design-asset-path-placeholders.md`), before the name is looked up. The problem still names the address as written, so a broken one is found in the page by it.

## Where are the tests?
- `tests/designer_ai_check_test.php`.
