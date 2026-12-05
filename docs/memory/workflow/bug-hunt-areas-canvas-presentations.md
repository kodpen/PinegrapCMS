---
name: bug-hunt-areas-canvas-presentations
description: Bug hunt of Artifact Canvas presentations (2026-12-03, #13108): scene strip, Present's bar and options, Slides outside the editor; five faults fixed, what read clean, the screens
---

## What was the area?
- Presentations in the Artifact Canvas (CP1, CP2, CP4, CP5: #12560, #12652, #12870, #12897): the scene strip in every tool, Present's bar and its play options, the Slides view outside the editor (file window, Quick Look, a channel, a phone). The .pptx save was hunted on 2026-12-02 (`bug-hunt-areas-pptx-save.md`) and left out.

## What did it fix?
- The strip drawn again went back to its start: a picked card past the view was hidden, its "…" menu opened at the window's edge (`ui/image-editor-scene-strip.md`). Also the phone's Animate sheet copy.
- The Slides view's Present on a phone had no way back; a swipe now goes on or back (`platform/office-pptx-present.md`).
- In that Present Tab always went to Close, never to a canvas's Play.
- Quick Look's previous-file arrow lay over the Slides thumbnails (`platform/canvas-slides-preview.md`).
- The editor's Present let Tab walk on to the editor's hidden controls (`ui/image-editor-present-bar.md`).

## What read clean?
- Present's play: P, the stay, the line, loop, an option changed while playing (re-armed, one undo step), Escape closing the card first.
- The channel card's pill and Present, its Slides in the Preview, playback by the canvas's options; Quick Look and the file window on a 3-scene .png canvas; the folded one-scene strip and the card menu on a phone. No script error on any screen.

## Which screens were opened?
- On a sandbox at 1440 and 390 px, light and dark: the editor with 1, 2, 5, 8 and 12 scenes in Select and Animate, Present and its Options card, a channel's canvas card, its Slides and Present, Quick Look and the file window.

## What was left?
- Present's hint "Press Esc to leave" also shows on a phone, which has no Esc; a wording change, not taken.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/canvas-presentation-doors.md
