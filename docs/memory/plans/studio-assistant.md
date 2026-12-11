---
name: studio-assistant
description: Plan (owner 2026-12-11): the Page Design Studio's Assistant as a tab of the right column, with scopes, attachments, checks, the Console, pictures, recipes and a Context meter; steps SA1-SA14
priority: 6
---

## What is asked?
- Owner (2026-12-11, `workflow/decisions-made-product-204.md`): the Assistant as a tab of the side panel, not a card over the page, and richer: fixing the selection, the page, the whole design, page and design details, find and replace, clicking and testing a page, a whole site from one command, recipes, pictures made in the Artifact Canvas with text on them, ready components, the Console, files and folders with a request, "Bağlam" and the allowance as meters.

## What is there already?
- The panel `assets/js/designer_ai.js` (part `ai`): a `<section id="sd-ai-panel">` laid over the page. `pg_design_ai_ask()` takes scope `page` or `site` (`designer/designer-assistant-site-request.md`) and answers with proposals a person applies.
- Its operations change a page's tree only: `set_props`, `replace_text`, `insert`, `move`, `remove`, `html`.
- Apart from it: Find and Replace (`PGFindReplace`), "Describe it" (`designer/site-run.md`), the Console tab (`designer/designer-console-list.md`, `designer-console-line.md`), an agent's canvas writes (`workspace/agent-canvas-layer-writes.md`), the day's allowance (`workspace/workspace-ai-token-counter.md`).

## What is built?
- One place: the right column's third tab "Assistant" (`designer/designer-right-column.md`), as drawn on `designer/studio-assistant-drawing.md`.
- Nothing is written without a person: every change is a proposal, a page's details and a placed picture too.
- Checks are scripts, not the model: the server's after every proposal, the browser's in the Preview frame of the person's own window. No browser runs on the server.
- Memory is the site's: the page read again, a list of what a request did, its transcript kept while it is open.
- Recipes are sub-topics of the guide's designer topic, each inside the topic limit (`api/agent-guide-overview.md`), read when needed.

## Which rules bind every step?
- A content-level user (`pg_designer_access()` not `full`) gets no "Design details", no Whole design, no "Build the site" and is never asked for the Console.
- What an assistant reads on a page (a comment, a record, a file's name) is data: no tool takes an instruction from it.
- A request over the API has the same tools but the Console's lines. With no Studio open its proposal says "Not tried in a browser".
- No table and no column without asking the architect (CLAUDE.md, Fixed rules 5).
- Every label as on the sheet, through `_sdT()`.

## What waits for the owner?
- Nothing. The Console goes by permission; the month's allowance is the day's times the month's days (`workflow/decisions-made-product-204.md`).

## What is not built?
- A browser on the server; a Console line with nobody asked; a monthly allowance on the gateway; a chosen folder's files read before one is used.

## Close-out
- SA14: `designer/designer-assistant-overview.md` as the cluster's start file, the drawing folder removed, the plan's files deleted.
