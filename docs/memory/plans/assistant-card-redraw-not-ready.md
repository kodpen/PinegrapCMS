---
name: assistant-card-redraw-not-ready
description: Plan assistant-card-redraw, ASC1: the card while an assistant is switched on but cannot answer (a key, the licence or its application is missing): the chip says "not ready", no tiles
---

## What if an assistant is on but cannot answer?
- On is the switch (`ws_talk_assistant_on()`). Able to answer is more: Pinegrap AI `ws_ai_ready()`, Claude `ws_claude_ready()`, a model assistant its passed test. A key, the licence or the application can be missing while the switch is on.
- The card's shape still follows the switch: the digest, "Sizi bekleyenler", the box. The four tiles are for a site where nothing is switched on; they are not drawn here.
- The chip names one that can answer, in the chip's order, when there is one.
- None can answer: the chip reads "{name} · not ready" ("{name} · hazır değil"), with no tone, the face as in the ready chip; {name} is the first switched-on one in the chip's order.
- The digest keeps its own sentence for this state ("… is not ready, so no digest is written."); the chip never says "ready" above it.
- Tests: the pure function that picks the chip, for each of the three: can answer, on but lacking, off.

## Why?
- The drawing has no board for it. Found while ASC1 was built: the chip said "Pinegrap AI · hazır" above a digest saying that Pinegrap AI is not ready.

Related: docs/memory/plans/assistant-card-redraw-screens.md, docs/memory/plans/assistant-card-redraw.md
