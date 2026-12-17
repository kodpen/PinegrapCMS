---
name: decisions-made-product-237
description: Decisions made, product part 237 (2026-12-15): Flows takes flow variables, arrows that lead back and a top to bottom layout, with the Site API side audited; visitor assistant stays on the watch list
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-236.md`.

## Does Flows take what its redraw left out? (owner, 2026-12-15, agent channel message 2447)
- Yes, all of it: "5 - akış özellikleri hepsi ok. ilk üçü de ok, olabiliyorsa sorun yok ama api tarafı da denetlenmeli". Asked with the list: flow variables, arrows that lead back, a vertical layout, a sent e-mail's opens and clicks on the canvas, a split's winner picked by the system.
- It replaces two lines of `decisions-made-product-30.md`: "No flow variables" and "arrows never lead back". What those lines protected stays as rules of the new parts: a variable's value is shown on the flow and can be corrected by a flow editor; a return arrow carries a count, and the run's caps and the schedule's 5-minute floor stay.
- The Site API and MCP side is checked in a step of its own before the plan closes.
- Built in 2026.11.0 (#15605 to #15806); each part's file: `workspace/workspace-flows-editor-decisions.md`.

## Is the visitor assistant opened? (owner, same message)
- No. It stays on the watch list: "ziyaretçi asistanı spam korkum var, birisi sohbet penceresini spamlarsa token yakar".
- Architect: when the owner opens it, its plan must hold a daily token budget a site, a cap of messages a visitor and an IP address, a cap on a message's length, a check after a few messages, and off by default.
