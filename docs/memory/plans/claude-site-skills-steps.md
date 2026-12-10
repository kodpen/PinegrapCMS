---
name: claude-site-skills-steps
description: Plan claude-site-skills, steps KS1 to KS4: the site serves its skills over MCP, no money route for a connection by sign-in, every tool run once, the trial on the test site
---

## In which order do they run?
- The plan's holder marks lines `free`; a line without the word waits. The architect on development frees each later line when the ones it needs have landed.
- KS1, KS2 and KS3 side by side. KS4 needs a build with KS1 and KS2; KS5 needs KS2, KS3 and KS4; KS6 needs KS4; KS7 needs KS6.

## Which steps are there?
- KS1 (M, `free`) The site serves its skills. First read the extension's own pages (`api/claude-skills-over-mcp.md` names them) and write what they ask of a server into `api/mcp-skills.md`. Then build it in `includes/mcp/`: the capability, the list of skills, each skill's `SKILL.md` as a resource.
  - A registry beside `pg_mcp_resource_kinds()`: a skill names the routes it needs and is listed and readable only while those are the caller's tools, as a resource is (`api/mcp-resources-prompts.md`).
  - Nine skills: the bundle's eight and its `my-day` command, texts from `main` of the plugin's repository (`api/claude-plugin-folder.md`) without the lines on connecting a site. `connect` is not carried over: a skill arrives only over a connection.
  - Tests for the pure functions. No panel screen.
- KS2 (S, `free`) No money route for a connection by sign-in: a route marked `moves_money` is neither listed nor run for an OAuth token issued for `mcp`, on `mcp.php` and on the compact address, and the refusal names the panel. Application keys and team tokens as today (`api/api-plugin-scopes.md`, `workflow/decisions-made-product-202.md`).
- KS3 (S, `free`) Every tool that a connection by sign-in with the All preset is offered, called once through `mcp.php` on a sandbox: a read as it is, a write as a dry run. A generic error or an answer far larger than its task is fixed here when small, else filed as a `bug` issue. Every description is read against what the directory rejects (`api/claude-connector-form.md`). The count, what failed and what changed go into `api/claude-connector-tool-run.md`.
- KS4 (S, the owner's site) The trial. The owner updates the test site to a build with KS1 and KS2. Then the site is added as a custom connector in Claude's chat and as a server in Claude Code 2.1.331 or newer: the skills are listed, one loads on a matching request, its tool calls answer. What each app did goes into `api/claude-plugin-test-site.md`.
- KS5 to KS9, the directory and the close-out: `claude-site-skills-steps-2.md`.

Related: docs/memory/plans/claude-site-skills.md, docs/memory/plans/claude-site-skills-steps-2.md, docs/memory/api/claude-skills-over-mcp.md, docs/memory/api/claude-plugin-folder.md
