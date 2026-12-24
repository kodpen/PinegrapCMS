---
name: workspace-flow-ai-start
description: New flow with an assistant: the gallery's card "Describe it to the assistant" opens the Assistant column with a guide and three examples; the drafted flow opens on the canvas under a strip
---

## What does the gallery's card do?
- Owner (2026-12-24, `plans/flow-draft-in-assistant.md`): "asistan ile üret kutusundan input kaldıralım tıklanınca ekranın yanında asistana sor penceresi açılsın, kullanıcıya bilgi verilsin akışınızı tarif edin gibi."
- Beside "Empty canvas" in the Flows gallery stands a card without a field; its one button "Describe it to the assistant" opens the panel's Assistant column by the column's own width rule (`ui/assistant-panel.md`).
- The flow is made in the talk, where the assistant asks for a permission or a missing choice (`assistant-permission-tools.md`). There is no second way that asks a model for a flow from one sentence.

Related: assistant-permission-tools.md, assistant-permission-card.md, ../ui/assistant-panel.md, ../ui/assistant-panel-flow-draft-card.md
