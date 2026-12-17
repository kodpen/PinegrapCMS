---
name: decisions-made-workspace-76
description: Decisions made, workspace part 76 (2026-12-17): Data tables move out of the Workspace the way automation flows did: on behind the right, no switch of their own, the ws_ names kept
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-75.md`.

## Do Data tables stay inside the Workspace? (owner, 2026-12-17, agent channel message 3118)
- Before: Data tables opened only where the Workspace was on; their screens, actions and API routes sat behind `ws_enabled()`.
- Owner: "workspace içinde olması başta maküldü ama veri kısmını workspace dışınada taşımak daha iyi olacaktır bu genişleme ile birlikte (aynısı flow için yapıldı ve memnunum)".
- So Data follows automation flows (`workspace/automation-flows-decisions.md`): on at every site behind the right only, also with the Workspace off; no switch of its own; one gate; its own main menu row; its screen outside the Workspace shell; the API module stays on.
- What lives in a channel (a share with a channel, a channel's table and its card, a row added from a message) is offered only while the Workspace is on.
- For running sites: tables, function names, API routes, objects, events and MCP tools keep their `ws_` and `workspace.` names; nothing is renamed and no data is moved. A site with the Workspace on sees its Data as before.
- The beta was published on 2026-12-17 and three sites were updated (owner, agent channel message 3136); sites of the stable channel hold no Data tables yet. The plan changes nothing those sites hold: it adds columns, a table and gates, and every table starts closed to the site.
- Built by #15862, #15959, #15978 and #15960 (`workspace/data-site-overview.md`).

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/data-site-overview.md, docs/memory/workspace/automation-flows-decisions.md
