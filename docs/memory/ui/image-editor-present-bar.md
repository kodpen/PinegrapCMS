---
name: image-editor-present-bar
description: Present's bar (Previous, "{n} / {total}", Next, Play or Pause, Options, Close), when it hides, P, and the play options kept in the canvas as doc.present (auto, stay, loop), validated on save (CP4)
module: image_editor
---

## What is on Present's bar?
- At the foot of `.pgie-present` (`pg_image_editor_present.js`): Previous, "{n} / {total}" (a hidden live line says "Scene {n} of {count}"), Next, Play or Pause (`P`), Options, Close.
- It hides after the pointer rests three seconds (`M.PRESENT_BAR_REST`, `M.presentBarHides()`), the pointer with it; a move, a key, a touch or a focus brings it back.
- It never hides while one of its buttons shows the keyboard's focus (`:focus-visible`) or the Options card is open: a button clicked with the mouse keeps the focus without showing it and would hold the bar for ever.
- A press on the bar or the card never moves on; a press elsewhere closes the card. Escape closes the card first, then Present.
- Tab goes round the bar and the card (`trapTab()` with `present.box`, #13108); before, it went on to the editor's hidden controls under Present.
- Closing gives the focus back to the control Present was opened from while it shows; else the head's menu button (a phone, where Present sits in that closed menu), else the stage (`M.presentBackTo()`, #15018). Before, on a phone it fell to the page's body.

## What are the play options?
- `doc.present` in the canvas document: `auto` (bool), `stay` (`'scene'` or 5, 10, 20, 30 seconds, `M.PRESENT_STAYS`), `loop` (bool). Absent or odd reads as off, the scene's own time, off (`M.presentOptions()`); set back to all three off, `M.presentOptionsSet()` deletes it, so the canvas saves as one never set.
- `pg_image_edit_validate()` refuses it (error `present`) on a picture (no `artboard`), with another key, or another value (`pg_image_edit_present_valid()`, strict types: `'10'` and `1` are refused).
- The card "Options" (from the bar): switch "Play automatically", chips "Time on each scene" (The scene's own time, 5 s … 30 s), switch "Back to the start at the end". Each change is `Editor.change()`: one undo step, saved with the canvas's next save.

## How does playing go?
- A scene stays `M.presentStay()`: its own duration or the seconds chosen, never under 2 s (`M.PRESENT_STAY_MIN`); then `M.presentNext()` gives the next scene, the first again with loop, or -1 and playing stops.
- Play on the last scene without loop begins from the first (`M.presentPlayFrom()`). A move by hand while playing starts the new scene's stay; Pause keeps what is done of it.
- With `auto` Present starts playing when it opens; with `prefers-reduced-motion: reduce` never (`M.presentAutoStart()`): scenes are drawn at rest and Play still moves on by the stay; the card says so.
- A thin line on the scene's lower edge (`.pgie-pleft`) shows the time left (`M.presentLeft()`), stepped every 250 ms; it shows only while playing.

## Where is it tested?
- `tests/image_editor_present_test.php`: options read and set, each stay, next with and without loop, auto start under reduced motion, the bar's rest, `P`, the validator's cases, the labels.

Related: docs/memory/ui/image-editor-present.md, docs/memory/ui/canvas-presentation-doors.md
