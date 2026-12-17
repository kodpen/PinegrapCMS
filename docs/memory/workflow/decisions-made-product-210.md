---
name: decisions-made-product-210
description: Decisions made, product part 210 (2026-12-11): the voice message tool is closed to an AI app connected by sign-in; the connector form waits for Anthropic's answer on the URL pattern
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-209.md`.

## May an AI app connected by sign-in make a voice message? (owner, 2026-12-11, agent channel poll 105, message 1654)
- How it came up: Claude's connector form asks the publisher to acknowledge that the server uses no AI model to make pictures, video or sound. `workspace_messages_voice` speaks a text with the site's speech service, a speech model, and was a tool of a connection by sign-in (`api/claude-connector-form-open.md`).
- Owner (2026-12-11): he chose "Araç girişli bağlantıya kapansın". The tool is neither listed nor run for an OAuth token issued for `mcp`, as the money tools are (`decisions-made-product-202.md`).
- Unchanged: an application key and a team devices token keep the tool; the panel and the REST API are not touched; the consent screen stays as it is.
- Not chosen: "Kutu işaretlensin, notta açıklansın" (the tool stays and the form's notes explain it), "Başvuru beklesin".
- For running sites: from the version that carries step KS5b, an AI app connected by sign-in that sent voice messages no longer can; a person or an application agent still does. The refusal says so.

## What is the architect's part?
- Architect (2026-12-11): a second route mark beside `'moves_money'`, read in the same place of the MCP server, with its own refusal code and its own pinned list in `tests/api_plugin_scopes_test.php`. A later route that makes a picture, a video or a sound with a model takes the mark. Step KS5b of `plans/claude-site-skills-steps-2.md`.
- Architect (2026-12-11), on the form's partner note: "URL pattern" can be chosen, but the form says such connection modes are supported for partner servers only. The plan's rule for a pattern that is not offered holds: the owner first writes to `mcp-review@anthropic.com`, and the submission waits for the answer. The letter and the texts to paste were proposed to him by KS5's worker. The owner ended the wait on 2026-12-17 (`decisions-made-product-247.md`).

Related: docs/memory/plans/claude-site-skills-steps-2.md, docs/memory/api/claude-connector-form-open.md, docs/memory/api/api-plugin-scopes.md, docs/memory/workflow/decisions-made-product-202.md
