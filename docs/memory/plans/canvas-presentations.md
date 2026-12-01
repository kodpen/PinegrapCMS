---
name: canvas-presentations
description: Plan (owner 2026-11-29): a presentation is a canvas with scenes, saved as .pptx: the strip, "New presentation" doors, what outputs take, Present's bar and autoplay; CP1 to CP6
priority: 6
---

## What is asked?
- Owner (2026-11-29, the architect's window): "sunum oluştur düğmemiz yok, sunum hazırlayabiliyoruz ama yeni ekleyemiyoruz, artifact a birden fazla tuval ekleme izin verelim görsel çıktılar için seçilen tuval çıktı alınır, sunum için tüm tuvaller, ayeıca sunumlarda görüğntleme alanlarında otomaitk oynatma gibi seçenekler olsun."
- What was found: all of it rests on what is built. A canvas holds up to 50 scenes, Present shows them and Save animation makes a PDF of them (`ui/image-editor-scenes.md`, `ui/image-editor-present.md`); but the scenes show only in the Animate tool, nothing is called a presentation, Present has no bar, and no output says which scenes it took.
- Drawn: `ui/canvas-presentations-drawing.md`, boards P1 to P5; where a board and the steps' words differ the drawing wins.

## Which rule holds after it?
- A presentation is a canvas with scenes, saved as a .pptx (owner 2026-12-01, `workflow/decisions-made-product-131.md`); no new table. The word on the screen stays "scene".
- The scene strip is part of a canvas in every tool, not of the Animate tool.
- A picture output is the open scene; PDF, video, GIF and Present take every scene; an output of a canvas with several scenes says which it took.
- How a presentation plays (by itself, the time on a scene, from the start again) is kept with the canvas, so whoever opens it gets the same.
- Outside the editor a canvas with two scenes or more reads as slides and can be presented.
- Architect (2026-11-29): the owner's 2026-11-01 decision stands: nothing is published on the site and there is no share link (`ui/image-editor-present.md`). His new words ask for neither.

## What must it never do?
- Change the schema: scenes and the play options live in the canvas's document; `pg_image_edit_validate()` is the gate.
- Change a canvas of one scene: no strip opened, no note, nothing new in its saves.
- Give a picture's editor (no `doc.artboard`) scenes: a picture's base is one server render.
- Move durations and transitions out of the Animate tool, or raise `SCENE_MAX`.
- Start playing by itself for a person who asked for reduced motion.

## Which steps? (tests red first; each waits for the one before it)
- CP1 (M) the scene strip as a dock of every tool on a canvas, folded with one scene. Opened on a sandbox.
- CP2 (S) after CP1: the "Presentation (16:9)" size and the two "New presentation" doors. Opened on a sandbox.
- CP3 (S) after CP2: outputs say what they take; "All scenes as a PDF…" in the Save menu. Opened on a sandbox.
- CP3b (M) after CP3: a presentation saves as a .pptx; the scene's picture goes under the Save arrow. CP3c (M) after CP3b: text and pictures as PowerPoint's own boxes. Opened on a sandbox.
- CP4 (M) after CP3c: Present's bar and the play options kept with the canvas. Opened on a sandbox.
- CP5 (M) after CP4: a canvas of two scenes or more as the Slides view with Present, in the file window, Quick Look and a channel. Opened on a sandbox.
- CP6 (S) close-out after CP5: the lasting facts to `ui/`; this file and its two steps files deleted.
- Detail: `canvas-presentations-steps.md` (CP1 to CP3), `-steps-3.md` (CP3b), `-steps-4.md` (CP3c), `-steps-2.md` (CP4 to CP6).
- One worker at a time: every step changes the editor's scene parts.

## What is not covered?
- Speaker notes, a presenter's second screen, a remote control: not asked.
- The slide strip that scrolls sideways in the .pptx preview and in Design examples: issue #12541, a fault of its own; CP5 builds on the strip as that issue leaves it.

Related: docs/memory/ui/canvas-presentations-drawing.md, docs/memory/ui/image-editor-scenes.md, docs/memory/ui/image-editor-present.md
