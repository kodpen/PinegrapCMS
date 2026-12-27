---
name: assistant-chain-card-drawn
description: How the one card of a chain of changes is drawn and pressed in every assistant window and under a channel answer: its lines, ticks, the run step by step, the danger confirm, who sees no button
module: assistant_panel
---

## Which script draws the card of a chain of changes?
- One shared drawing for the Assistant column, the dashboard, the Artifact Canvas, the Studio's Assistant tab and a channel's answer; the data is `ws_change_chain_card()` (`workspace/assistant-chain-card.md`).
- A press goes only through the action `ws_ai_chain_step`, one step a request (`workspace/assistant-chain-apply.md`).

Related: docs/memory/workspace/assistant-chain-card.md, docs/memory/workspace/assistant-chain-apply.md
