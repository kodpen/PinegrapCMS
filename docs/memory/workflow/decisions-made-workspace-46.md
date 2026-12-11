---
name: decisions-made-workspace-46
description: Decisions made, workspace part 46 (2026-11-21 on): the conversation timeline smaller in both ways, Ctrl and Shift with the wheel, the keyboard; its card carries shortcuts to what a message holds
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-45.md`.

## How big is the conversation timeline, and how is it zoomed and moved? (owner, 2026-11-21, in the architect's window)
- Owner, with a picture of the strip built from words (#11027, `decisions-made-workspace-44.md`): "çizmeden işi verdiğin için saçma sapan oldu ben çizersin diye güvenerek sana vermiştim. planı düzgün yap."
- Owner, the same hour: "az daha dar olsun enden de ve klavye kısayolları ile çalışsın ctrl ve shift scroll ile yaklaş uzaklaş ve kaydır".
- Smaller in height and in width: it no longer takes the whole row. Ctrl with the wheel zooms in and out, Shift with the wheel moves along the conversation, and all of it works from the keyboard.
- Architect (2026-11-21), the sizes and the rest of the drawing: one well 30 px high and at most 420 px wide at the end of the tabs row; a day a column under its date, a run one bar cut into its writers, a wait the space between bars; a decision the only mark; the zoom buttons inside the well.
- Replaced for a wide screen on 2026-12-04: an upright rail in place of the scrollbar (`decisions-made-workspace-54.md`), not built yet; the zoom, wheel and keyboard rules stay.
- Architect: the plain wheel over the well is left to the page, so a pointer resting on the head never catches a scroll; before, the plain wheel moved the strip.
- The drawing: `workspace/channel-timeline-drawing/timeline.html` (removed once built; in git at `592ad1f18a`) (boards 1 to 9, `timeline-dark.jpg`, `timeline-light.jpg`). Built in #11047; in words: `workspace/workspace-channel-timeline.md` with its `-zoom` and `-card` files. No schema and no API change.

## What does the timeline's card offer beside the message's words? (owner, 2026-11-21, in the architect's window, on the drawing)
- Owner: "daha iyi bu sefer karar dışındaki kanal içi öğeler içinde kart içinde kısayol olsun. görsel ve tablo dahil (önizlenmesi şart değil sadece ne oldukları belirtilse yeter) bu görevi @arge ye verelim o iyi yapar".
- Every thing a message carries in the channel but a decision is a shortcut in the card: a row naming what it is (kind and name), opening it. A picture and a table too, with no preview.
- Architect: a decision keeps its plain line since the message is the decision; four rows at most, then one row for the rest; a row only for what the viewer may open; the card stays under the pointer and is reached by Tab.
- The research agent builds the step (TR1).

Related: docs/memory/workflow/decisions-made.md, docs/memory/workflow/decisions-made-workspace-44.md, docs/memory/workspace/workspace-channel-timeline.md, docs/memory/workspace/workspace-channel-timeline-card.md
