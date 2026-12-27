---
name: designer-canvas-script-start
description: How the designer canvas starts a design's own scripts as the published page does: linked, then inline, then modules; readyState, DOMContentLoaded and load held until all have run; what is left out
---

## Why does the canvas not simply add the script tags?
- The scripts start after the canvas is drawn (`designer-canvas-design-assets.md`), when `document.readyState` is `complete` and `DOMContentLoaded` is past. jQuery before version 3 then runs a `ready` function at once, in the middle of the script that registers it (`me.start is not a function`), and a `DOMContentLoaded` or `load` listener is never called. An added inline script also runs before the linked ones added ahead of it have arrived (`jQuery is not defined`).
- The published page never had these faults (#21795).

## In which order do they run?
- As `get_page_content.php` prints them: the linked files in row order, the JSON blocks, the inline files, then the modules (linked, then inline). Each group waits for the one before it; a file that fails to load or throws does not hold the rest (`_sdCanvasScriptsStart()`).

## What does a script see while they start?
- `_sdCanvasHold()` answers `document.readyState` with `loading` (`interactive` for the modules) and keeps the `DOMContentLoaded` listeners of the document and the window and the `load` listeners of the window. When all have run it calls them once, in that order, and takes itself off the document; `load` comes one timer later, since jQuery 3 runs its `ready` functions in a timer, and after the canvas's own `load` when that is still to come. A `window.onload` a script sets is called too.
- It works on the document, not on jQuery: `jQuery.holdReady` would serve one library, and only a copy that is on the page as `window.jQuery`.

## What is not held?
- Only the scripts it marks as the design's own (`_sdOwn`) and code that runs outside a script element are held. The framework's bundle, the platform's scripts (`pg_fx.js`, `pg_scroller.js`, `pg_theme_switcher.js`) and a Custom HTML element's script see the document as it is.
- A linked module that exports components (`getOrCreateInstance`: Bootstrap 6) keeps its listeners uncalled: it would rebuild the form controls the editor selects. `_sdBootModuleWidgets()` starts what the canvas needs from it.
- Tried with jQuery 1.11.0, 2.2.4 and 3.7.0, a moved style's canvas logs the same lines in the same order as its public page (2026-12-26).
- `readystatechange` and `pageshow` listeners are not replayed.

Related: docs/memory/designer/designer-canvas-design-assets.md, docs/memory/designer/design-asset-records.md
