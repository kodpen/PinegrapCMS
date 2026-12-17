---
name: bug-hunt-sketch-drawing
description: The Sketch tool's drawing hunt (2026-12-17): Alt+arrow sizing that never ran, a second tab writing its older sketch over the newer one, and what was read clean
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

## What was left?
- An unsaved new design keeps its sketch under `pg_proto_sketch_new`, so a new design abandoned before its first save leaves its sketch to the next new design in that browser (the Canva start writes that key on purpose).
- A change made in another tab during a drag here is overwritten by the drag's release, as before.
- `pg_designer_sketch_details()` reads a failed query as "address free"; Save's own check still runs.
- Not run in a browser.

Related: docs/memory/designer/bug-hunt-sketch.md, docs/memory/designer/prototype-sketch-tool.md
