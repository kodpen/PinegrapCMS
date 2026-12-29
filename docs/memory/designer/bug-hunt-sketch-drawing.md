---
name: bug-hunt-sketch-drawing
description: The Sketch tool's drawing hunt (2026-12-17): Alt+arrow sizing that never ran, a second tab writing its older sketch over the newer one, two faults fixed after it
---

## What was hunted?
- The drawing part of the Sketch tool in `assets/js/style_designer.src.js` (`_sdSketch*`: store, undo, press, drag, release, keys, heading input, chip and More menus, the picture chooser, the build host) and the canvas core's `key()` in `assets/js/pg_graph_canvas.js`; the server's `sketch_details` and its gate in `includes/panel/designer.php`. The parts covered by `bug-hunt-sketch.md` were not read again.

## What was fixed?
- Alt and an arrow on a selected box did nothing: the canvas core returned on every Alt key before the adapter. Now `altArrow()` passes it through (`prototype-sketch-keys.md`).
- Two tabs of one design: the tab left open kept the sketch it read at first and wrote it over the other tab's newer one at its next change. Now it takes the newer one from the `storage` event (`prototype-sketch-tool.md`).

## What was read clean?
- `sketch_details` and `sketch_ai` are closed to content-level operators by the allow-list; nothing of the sketch is written on the server.
- The builder escapes headings, names and the site name (`escapeText()` in `pg_sketch_builder.js`); `_sdSketchPicSrc()` keeps only a site path or http(s); the picture comes from the designer's chooser.
- Typing: the heading input stops its keys; the core ignores keys in inputs, selects and editable text.

## What was fixed after the hunt?
- A new design's sketch was kept under one key, `pg_proto_sketch_new`, so a new design abandoned before its first save gave its sketch to the next one. Now each unsaved design has its own key (`sketch-new-design-key.md`).
- A failed query of `sketch_details` could read as "address free". It now runs on `db_q()` and answers `status: error` with "The address could not be checked. Try again." (`sketch-page-details.md`). PR #16111.

## What was left?
- A change made in another tab during a drag here is overwritten by the drag's release, as before.
- Two tabs of one design were run in a browser by `december-studio-walks-left-untried-hunt.md`: as written here; Undo in the other tab brings its box back.

Related: docs/memory/designer/bug-hunt-sketch.md, docs/memory/designer/prototype-sketch-tool.md
