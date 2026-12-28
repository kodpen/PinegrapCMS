---
name: workspace-flow-ai-start
description: New flow with an assistant: the gallery's card "Describe it to the assistant" opens the Assistant column with a guide and three examples; the drafted flow opens on the canvas under a strip
---

## What does the gallery's card do?
- Owner (2026-12-24, `plans/flow-draft-in-assistant.md`): "asistan ile üret kutusundan input kaldıralım tıklanınca ekranın yanında asistana sor penceresi açılsın, kullanıcıya bilgi verilsin akışınızı tarif edin gibi."
- Beside "Empty canvas" in the Flows gallery stands a card without a field; its one button "Describe it to the assistant" opens the panel's Assistant column by the column's own width rule (`ui/assistant-panel.md`).
- The flow is made in the talk, where the assistant asks for a permission or a missing choice (`assistant-permission-tools.md`). There is no second way that asks a model for a flow from one sentence.

## What does the talk show then?
- `pgAssistantPanel.guide(guide, from)` draws "Describe your flow: what starts it, what should happen and who should hear of it" and three examples above the field, for Pinegrap AI and Claude alike. An example fills the field and sends nothing.
- `ws_flow_ai_start_examples()` picks the three from what the site has (a form, an invoice, an order; else a time or a start by hand); each can be drawn with the boxes there are.
- In the flow layer over a channel the same column opens and the layer stays: the column stands in the layer (`ui/assistant-panel-over-window.md`). Before #21209 the card closed the layer for a talk in the Workspace's centre.

## When does the drafted flow open by itself?
- On the Flows screen, when the answer that just came holds one waiting draft: the canvas opens it under the strip "check every box before you publish". Under 1200 px the column gives way to it.
- Never over unsaved work or an open dialog: the draft stays on its card, and "Open as a flow" asks before the unsaved work goes. Two waiting drafts, and any other screen, wait for the button too.

## When is the card dimmed?
- `ws_flow_ai_start_state()`: the person has no assistant right (`core/assistant-right.md`), or no assistant is set up; one sentence says which, and there is no button. A role-3 member has no gallery, so sees no card.

## Which fault went with it?
- On a phone the canvas's "Add a box" button stood over the gallery with no flow open; it is hidden until a flow is drawn (#20152).

## Tests
- `tests/workspace_flow_ai_start_test.php`, `tests/assistant_panel_test.php`, `tests/assistant_panel_cards_test.php`.

Related: assistant-permission-tools.md, assistant-permission-card.md, ../ui/assistant-panel.md, ../ui/assistant-panel-flow-draft-card.md
