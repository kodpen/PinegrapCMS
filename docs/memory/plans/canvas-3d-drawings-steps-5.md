---
name: canvas-3d-drawings-steps-5
description: TH12, TH13a, TH13b, TH14 of plans/canvas-3d-drawings.md: the page component that turns a thing with the mouse, short loops, the close-out; what the plan leaves out and what is open
---

## What does TH12 build?
- Palette › Content › "Turning object", after Video, by `designer/palette-component-rules.md` and, for its script, as `designer/page-scroll-components.md`.
- Markup: a square box that hides what runs over, in it the set as an `<img>` as wide as its columns, so the first view stands without a script; the columns are the square root of the views, rounded up. `data-pg-turn="36"`, `role="slider"`, a label, the arrow keys.
- `assets/js/pg_turning_object.js`, under 3 KB, only on a page with the marker (and in Preview): a drag turns it, a vertical swipe still scrolls the page (`touch-action: pan-y`), under reduced motion nothing turns by itself.
- Panel: "Object" with Select (the picker shows files whose name ends in `-turn` and a number; the number is the views), "Alternative text", the switch "Turn once when it comes into view", off.
- The set is left out of the page's picture sizes (`designer/responsive-images.md`): they would pick a width for one view. It loads when it comes near (`loading="lazy"`).
- Screen check: canvas, Preview and page with the mouse, a finger and keys; 1440 and 390 px.

## What do TH13a and TH13b build?
- TH13a is the fold and what a person makes with it, as built in `ui/image-editor-drawing-3d-loop.md`. TH13b is `seconds` on `draw_3d` and the background way `address`; it needs a talk's design with a drawing on it (TH6).
- The fold "Movement" in the drawing's panel: a select a thing (None, Floating, Spin, Sway, Swing, Pulse, Hop: `move`), "Length" 2 to 8 seconds, the row button "Make the loop" with "Takes one to four minutes." as its small line. An assistant: `seconds` on `draw_3d`, only when asked for something that moves.
- Made in the background as a talk's pieces are (`workspace/assistant-background-pieces.md`): a third way, `address`, whose row counts the answer's `step`. In the editor the panel's state line counts, and the tab may be closed: `want` is settled at the next opening.
- With a ground: an MP4 as a video layer (`ui/image-editor-clip.md`) under the words, so an exported video has them and its languages. Without: the canvas keeps the still, since a video layer has no transparency, and Save lays the animated WebP beside it as a file whose name ends in `-loop`, for a page's picture.
- No sound. On a page the still shows under reduced motion.

## What does TH14 do?
- The lasting parts of these files go into topic files in `platform/`, `ui/`, `workspace/`, `designer/` and `api/`, the user documentation's list gets the screens, the plan's files are deleted.

## What is not in the plan?
- A drawing program of the site's own behind an address and key: later, with the same calls. Sound. Scripts in a recipe. A person's own 3D files or pictures inside a recipe. Characters of any company.

## What is open?
- How many drawings a licence gets a day, and which licences: set at Kodpen after the first weeks' use.

Related: docs/memory/designer/page-scroll-components.md, docs/memory/workspace/assistant-background-pieces.md, docs/memory/ui/image-editor-clip.md
