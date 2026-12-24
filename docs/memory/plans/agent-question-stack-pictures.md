---
name: agent-question-stack-pictures
description: Plan agent-question-stack: how the stack draws a question whose options carry pictures (split on a wide screen, a thumbnail on each row on a phone)
---

## A question whose options carry pictures? (owner, on the drawing: "her seçimde görsel olan soru türü de var … çizimlere şimdi dahil et")
- The stack takes the box's shape from the same `pollShape()` (`workspace/poll-box.md`). `split` (single choice, no "Other", every option a picture) on a wide screen: the large picture at the left of the rows (11rem), following the row pointed at or focused, first the recommended option's, else the first; a press opens the viewer.
- `rows`, and `split` under 576 px: a 56 px thumbnail on each row that has a picture, between the number mark and the words; a press on it opens the viewer and never ticks the row.
- The rows scroll inside the card's height, the large picture does not. AQS2 draws both, AQS3 the phone's rows.
- Owner: why this kind was left out and what it may still need is looked at after the drawing; no step holds that yet.

Related: docs/memory/plans/agent-question-stack.md, docs/memory/plans/agent-question-stack-screen.md, docs/memory/workspace/poll-box.md
