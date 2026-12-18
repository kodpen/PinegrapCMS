---
name: designer-interactions-script-urls
description: Which interactions script file (pg_fx.min.js or its source) the published page, the designer canvas and the Preview load: one list from pg_fx_script_urls(), following development mode.
module: designer_fx
---

## Which file plays interactions on the page, the canvas and the Preview?
- One list, `pg_fx_script_urls()` (`includes/fn/designer_fx.php`) = `pg_js_bundle_urls('assets/js/pg_fx.min.js')`: the `.min.js`, or the source `assets/js/pg_fx.src.js` in development mode (`ENVIRONMENT_SUFFIX` `src`) and when the `.min.js` is missing. Each address carries its file's `?v=` time.
- The page: `pg_fx_inject()` asks it. The editor: `includes/designer_screen.php` hands it over as `sdDesign.fxScripts`; `_sdFxScriptUrls()` resolves it against the editor's address (no list: the bundle's name).
- The canvas (`_sdFxCanvas()`) appends each address once, in order (`async = false`, first one `#pg-fx-js`). The Preview's `_SD_PAGE_SCRIPTS` row for `data-pg-fx` answers `_sdFxScriptUrls()` through `files`, called when the Preview is drawn; `_sdPageScriptFiles()` takes a `files` row's addresses as they are (already versioned), a `file` row gets the editor's `?v=` stamp.

## Why?
- Before #16267 (issue #16251) the canvas and Preview named `pg_fx.min.js` themselves in every mode: in development mode they played the old bundle while the page played the source, and with the `.min.js` missing they lost interactions while the page kept them.
- `tests/designer_fx_test.php` pins it: the Preview row, `pg_fx_script_urls()` in `pg_fx_inject()` and `designer_screen.php`, no bundle name in the editor, `_sdFxScriptUrls()` under Node.

Related: docs/memory/designer/designer-interactions.md, docs/memory/designer/designer-preview-page-scripts.md, docs/memory/platform/development-mode.md
