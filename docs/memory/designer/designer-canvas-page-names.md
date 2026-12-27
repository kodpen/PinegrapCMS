---
name: designer-canvas-page-names
description: The names a published page gives a design's scripts and the one the designer canvas and the Preview window give: software_$ alone; why frontend.js is not loaded there, which names stay unknown
---

## Which name does the canvas give a design's scripts?
- `software_$`, the software's own jQuery with jQuery UI. `_sdCanvasPageNames()` puts three linked rows ahead of the design's JS rows on the canvas: the local `jquery.min.js` and `jquery-ui.min.js`, then `assets/js/pg_canvas_names.js`, the one line of `frontend.src.js` that makes the name (`jQuery.noConflict(true)`). `$` and `jQuery` stay the design's.
- Only for a design with a script of its own: the framework bundle, the jQuery row of the assets panel and JSON rows do not count. The rows are never saved, and the site never loads the file.
- Symptom it fixed: "software_$ is not defined" in the Console tab; the classic starter's `scripts.js` uses it in its `ready` function, so the rest of that function (menus, sliders, counters) never ran on the canvas.

## Why is frontend.js not loaded on the canvas?
- Its own `ready` code starts the toolbar, the edit regions, the installment fields and the menus, and asks the server. Nothing on the canvas may post or act for a visitor, so the name is given alone.

## Which names does a page have that the canvas has not?
- From `frontend.js`: `software` (`software.load()` …), `lang()`, `software_format_money()` and the other `software_*` functions. From the page's head: `software_path`, `software_directory`, `software_token`, `software_page_id`, `software_device_type`, `software_system_language`, `software_money_format`, `translate`.
- No design file or style of either starter, and no shipped template, uses them (counted 2026-12-27); `software.load()` stands only in page layouts, which the canvas does not run. Such a name still shows its error in the Console tab.

## Does the Preview window give it?
- Yes: `_sdPreviewPageNames()` writes the same three files into the Preview's `<head>`, where the page has `frontend.js`. Also for a design without a script row whose page markup (a Custom HTML element) names `software_$`. Before it, 48 of the 49 classic styles of a new site stopped in the Preview at `scripts.js:119`.
- The design's linked rows stand at the end of the body in their order, `{path}` filled (`_sdSitePath()`); the browser's own parser starts them, so nothing is held as on the canvas.

## What does a Custom HTML element's script find when it starts?
- On the page and in the Preview: `software_$`, and not the design's own jQuery: `get_page_content.php` prints the design's linked files just before `</body>`, after the element (tried on a page, 2026-12-27). A script that needs them waits for `DOMContentLoaded`.
- On the canvas: neither, since it runs when the canvas is drawn, before the linked files arrive. Starting it after them would hand it a jQuery the page does not.

## Tests?
- `tests/designer_canvas_page_names_test.php`; the Preview in `tests/designer_page_scripts_test.php`. Both tried in Chromium on the 49 classic styles of a new site.

Related: docs/memory/designer/designer-canvas-design-assets.md, docs/memory/designer/classic-style-to-design.md
