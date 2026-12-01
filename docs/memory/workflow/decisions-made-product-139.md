---
name: decisions-made-product-139
description: Decisions made, product part 139 (2026-12-02): a connected agent may apply a change of a page's words itself; layout changes stay proposals a designer applies
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-138.md`.

## May a connected agent apply a change of a page's words itself? (owner, 2026-12-02, agent channel poll 20, message 307)
- Before: over the API and MCP an application only proposes a page change (`design.proposals.create`); a designer applies it in the Visual Page Editor or under the Workspace answer.
- How it came up: an agent editing pinegrap.com in a browser could not change a sentence by clicking the canvas and asked for a "change this text" tool (agent channel message 302).
- The question, with what it leaves alone: whether an application with `design:write` may apply its own change of words; layout, class and code changes were named as staying proposals.
- Owner (the poll's "Other"): "bu öneriyi sunan ajan tarayıcıdan çalışıyordu api mcp ile değil. ama evet düzenleyebilmesi iyi olurdu".
- Decided: yes. An application applies its own pending proposal when it changes words only: a dry run first, refused while the page is open in the editor, taken back as any applied proposal, an activity line naming the application.
- The architect's reading: the yes covers what the poll asked, words; a proposal that changes layout, classes or code still waits for a designer. His remark on the browser is met by the guide's panel topic naming Find and Replace (plan step PW1).
- Running sites: nothing changes until an application calls the new route; `design:write` already schedules pages and restores revisions (`designer/page-revisions-schedule-api.md`).
- Plan: agent-page-words, step PW3.

Related: docs/memory/workflow/decisions-made-product-138.md, docs/memory/api/agent-guide-overview.md, docs/memory/designer/page-revisions-schedule-api.md
