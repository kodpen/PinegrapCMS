---
name: drawing-is-real
description: A drawing is made of the product's own parts, one to one, kept in the repo with every part told; a canvas of invented colours is never a drawing (owner, 2026-12-05)
---

## What did the owner say?
- Owner (2026-12-05, in the architect's window, after the Workspace's rounder look was built gray): "önceki çizimlerde her parça tek tek anlatılıyordu, inceleyip o şekilde versen bu sorunla kaşılaşmazdık".
- Pointing at `ui/picture-tiles-drawing/` (removed once built; in git at `592ad1f18a`): "çizimler temsili gibi değil direkt 1 - gerçek çizim olmalı, o şekilde görünmesi gerektiği işçiye planda verilir, işçi işi teslim etmeden kendi sandbox ında kurup dener, hata varsa düzeltir ready der".
- "senin çizimler bizim ui ile uyumsuz varsayımsal bir çizimdi bu yüzden işçi istesede arayüzü o çizimdeki gibi gösteremez bu tüm sayfaların tasarımını etkilerdi".
- What he met: the rounder look's canvases (agent channel messages 274, 277, 282) were hand-made SVG with four fills of their own, kept only in the channel, which a cloud worker cannot read. The words beside the plan gave no fill. RL2 and RL3 took the nearest tokens and the channel's head read as a gray box.

## What is the rule?
- A drawing shows the screen as the product can draw it. Two ways:
  - a sheet on `ui/look-sheet/sheet.css` and `boards.css` (model: `ui/picture-tiles-drawing/tiles.html`, removed once built, in git at `592ad1f18a`);
  - pictures of the real screen on a sandbox, with a small stylesheet laid over it whose every rule reads a token of the look (model: `workspace/workspace-channel-drawing/`, removed once built, in git at `592ad1f18a`).
- Never a canvas with colours, sizes or shapes of its own. A part the look lacks is asked for as a part first (`screen-described-in-plan.md`).
- It stands in the repo as a folder beside its memory file: the `.html` source, `-dark.jpg` and `-light.jpg`, the rules it was made with. A drawing shown in the agent channel is in the repo before a step is given out.
- Every part is told one by one on its board: what it is, its fill, line, size and order by token or class, its states. The first board is "Today, for the difference"; a table of parts and rules closes the sheet.
- The plan's step names the drawing's file and its boards.
- Once every step built from it has landed, its folder leaves the repo (`drawing-leaves-repo.md`).
- Owner (2026-12-05): "birlikte tasarım yaparken son hali hazır olmadan pr açma". While a drawing is still worked out with the owner, no PR is opened for it and no step is given out; drawing, memory and issue go in one PR once he has chosen.
- One screen is one drawing: a part he asked to change is in the next sheet, never left for a later one (his answer to poll 38: "timeline geri dönüşüm tasarımda yok").
- A picture is taken at a width where each rule it tells can be seen: a conversation from 1920 px, where a message box stops at its 90rem (`workspace/workspace-channel-drawing.md`).

## What does the worker do with it?
- Builds, opens the screen on its own sandbox, holds it against the drawing in both themes, fixes what differs, then labels `ready` (`screen-step-opens-screen.md`, `screen-follows-drawing.md`).
- Nobody approves the worker's picture: this brings back no approval round (`screen-described-in-plan.md`).

## Who checks the drawing itself?
- Its author, before showing it: every fill and size on it is found in `backend.src.css` by its token's name.

Related: docs/memory/workflow/drawing-leaves-repo.md, docs/memory/workflow/screen-follows-drawing.md, docs/memory/workflow/screen-described-in-plan.md, docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workspace/workspace-channel-drawing.md
