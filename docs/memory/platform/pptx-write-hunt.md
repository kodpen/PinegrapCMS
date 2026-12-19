---
name: pptx-write-hunt
description: Bug hunt of the .pptx writer (Artifact Canvas presentation save, 2026-12-19): three values PowerPoint's schema refuses fixed, what read clean, what was left
module: office_pptx_write
---

## What was fixed?
- A board longer than 56:1 wrote a slide side under one inch (ST_SlideSizeCoordinate): each side is now held inside the range and such a slide is its picture (`office-pptx-write.md`).
- Letter spacing 2 on a 4000 px text wrote `spc` 600000; held at ±400000 (ST_TextPoint).
- An outline wider than 2112 px at 1:1 wrote `a:ln w` past 20116800 EMU (ST_LineWidth); held there.
- Held ranges: slide sides 914400 to 51206400 EMU, `spc` ±400000 (`PG_PPTX_WRITE_SPC_MAX`), `a:ln w` at most 20116800 (`PG_PPTX_WRITE_LINE_MAX`), `sz` 100 to 400000, roundRect `adj` at most 50000.
- Tests: `tests/office_pptx_write_hunt_test.php`.

## What read clean?
- Text: control characters, `&`, `<`, `]]>`, emoji, Arabic, Turkish İ and ı escaped or dropped as XML 1.0 asks; an empty line keeps its `endParaRPr`. Invalid UTF-8 would empty the whole value, but every caller's text passed `json_decode()` and `mb_substr()`, so none reaches it.
- Parts: content types for every slide and both picture kinds, relationship ids per part, `cNvPr` ids unique per slide, slide ids from 256, master and layout ids from 2147483648; `sz` and `adj` in range. LibreOffice 7 converts a written file (a plain slide with text, rect, ellipse, and a picture slide) to PDF as drawn.
- What stays a picture (rotation, effects, motion, gradient, a group's keys, hidden layers skipped) is the editor's `M.slideBoxes()`; a box picture missing on disk or of another type turns the slide back to its JPEG.
- Callers: the editor's save (token by `hash_equals()`, folder edit access, at most 50 slides each at the board's size, temporary files deleted on every path), the agent's canvas save, the assistant's Download (talk channel read right).

## What was left?
- Every run is marked `lang="en-US"` and no paragraph `rtl="1"`: PowerPoint's proofing language and a right-to-left paragraph's direction are product choices, not faults.
- A font PowerPoint lacks is named, not embedded (`office-pptx-write.md`).
- Not opened in real PowerPoint or Keynote; the ranges were checked against ECMA-376's simple types.

Related: docs/memory/platform/office-pptx-write.md, docs/memory/ui/image-editor-presentation-save.md
