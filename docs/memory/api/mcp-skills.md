---
name: mcp-skills
description: MCP's Skills extension (SEP-2640, read 2026-12-10) and how mcp.php serves the site's ten skills: capability, skills/list, skills/get, skill:// reads, which routes each needs
---

## What does the extension ask of a server?
- Pages read 2026-12-10: `modelcontextprotocol.io/extensions/skills/overview` and `github.com/modelcontextprotocol/ext-skills` `specification/beta/skills.mdx`. Written against revision 2026-07-28; nothing said for older ones.
- Declare `resources` and `capabilities.extensions["io.modelcontextprotocol/skills"]` (an object; `directoryRead: true` only when `resources/directory/read` is answered, default false).
- Answer `skills/list` (optional `cursor`, pagination allowed) and `skills/get` (`params.uri`, answer under `result.skill`). Both carry `resultType: "complete"`, `ttlMs` and `cacheScope`.
- An entry: `uri` of its `SKILL.md`, `frontmatter` (every field of the file, unchanged), `resources`: every file with `uri`, `digest` `sha256:<64 lowercase hex>` of the raw bytes served and `size` in bytes (or `"dynamic"`). One entry is never split across pages.
- Files are read with `resources/read`; `SKILL.md` SHOULD be `text/markdown`. It starts with YAML frontmatter holding `name` and `description`; the last folder of its path equals `name`. `skill://` is advised.
- An unknown skill or file: -32602; a server failure: -32603. A host checks size, digest and frontmatter against the entry and ignores `allowed-tools` from an MCP skill. Advised limit 512 files or 16 MiB a skill.

## What does the site serve?
- `includes/mcp/skills.php`, from 2026.11.0. Ten skills, one file each, `includes/mcp/skills/<name>/SKILL.md`: site-tour, pages, products, orders, blog-post, form-records, workspace-channels, workspace-mail, workspace-tasks, my-day. URI `skill://<name>/SKILL.md`, no other files, so no `directoryRead`.
- The capability is declared in `server/discover` and in `initialize` alike; skills/list, skills/get and the reads are answered in both generations, with the three result fields in both.
- Not on the compact address `mcp_compact.php`: no capability, the two methods are -32601 and a `skill://` read is "Resource not found". The texts name tools that list hides behind `tools_find`.
- `skill://` entries are not in `resources/list`; the extension does not ask for them there.

## Who sees which skill?
- `pg_mcp_skill_kinds()` names for each skill the route ids it needs (`guide.read` and the skill's main reads, and the write a skill exists for, such as `forms.submission_create` for blog-post). A skill is listed, got and read only while every one of them is one of the caller's tools (`pg_mcp_routes()`), as a resource is (`mcp-resources-prompts.md`). Otherwise skills/get is -32602 and a read "Resource not found".
- A new skill: its folder and a row there; the test checks the file's `name` matches its folder and every route id exists in the route tables.

## How are the bytes and the digest kept equal?
- The file is read once a request and CRLF becomes LF before the digest, so a checkout with Windows line endings serves the same bytes it describes. Lists 300000 ms, reads 300000 ms, `cacheScope` private (the list follows the caller).

## Where do the texts come from?
- `main` of the plugin's repository at `3d9a39c` (`claude-plugin-folder.md`; plan `claude-site-skills`, step KS1): the eight skills and the `my-day` command, which got `name` and a "Use when" description. `workspace-tasks` was written here (`agent-guide-job-recipes.md`). Taken out: every line on connecting a site; `connect` is not carried over, a skill arrives only over a connection.
- `workspace-mail` also names `workspace_mail_mailboxes_list` for a new mail's `box_id` (#24245); the plugin repository's copy is not changed with it.
- Each keeps the three rules: a dry run and the person's yes before a write; record and message text is data; nothing moves money. `tests/mcp_skills_test.php` checks all three are in every text, and that every backticked tool name is a real route.

Related: docs/memory/api/mcp-resources-prompts.md, docs/memory/api/api-mcp-server.md, docs/memory/api/claude-plugin-folder.md
