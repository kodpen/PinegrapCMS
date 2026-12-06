---
name: image-editor-canvas-svg-clean
description: A kept Artifact Canvas document's svg layers, svgDefs and svgRootId cleaned by pg_svg_sanitize() when stored and when handed back (#13864): what stays, the sheet rule, where it runs
module: image_editor
---

## Is a kept canvas document's SVG sanitized?
- Yes, since #13864. Before, the browser's document was stored as sent: an `svg` layer's `markup` with `onerror`, or an unscoped `<style>` in `doc.svgDefs`, ran or restyled the panel of whoever opened the canvas next.
- `pg_image_editor_doc_svg_clean()` (`includes/fn/image_editor.php`) cleans each `svg` layer of `doc.layers` and of every closed scene's `layers`, `doc.svgDefs` and `doc.svgRootId`. Other layers and members come back as given; the document given is not changed.

## Where does it run?
- On keep: `pg_image_editor_canvas_doc_json()` (Files and Workspace canvases), `pg_file_versions_doc_json()` (a photo's save row), `pg_image_editor_animation_doc_json()`.
- On open: `pg_image_editor_canvas_open_doc()`, `pg_file_versions_open_state()`, `pg_image_editor_animation_file()`; so a document stored before #13864 is cleaned when handed back.

## What does the markup keep?
- What `pg_svg_sanitize()` keeps, the markup wrapped in an `<svg>` root (`pg_image_editor_svg_markup()`). A layer with nothing left gets `<g/>`, so the stage still draws it; `svgDefs` with nothing left is ''.
- Why are style sheets taken out first? The sanitizer renames every id (`pgsvg-<hash>-`) once a sheet keeps a rule, and layers point at ids in `svgDefs`. Each `<style>` is held by an empty `<g>` through the sanitizer, then put back as `pg_image_editor_svg_sheet()` cleans it.
- Which rules stay? Plain selectors (names, `.class`, `#id`, descendant and child combinators, not starting at `svg`) that start at a scope id, or whose every compound names a `pgsvg-<ten hex>-` id or class (an `i<n>-` before an id allowed): the shapes the SVG import leaves. Declarations as a style attribute's (`pg_svg_sanitize_style()`); at-rules and nested blocks go.
- The scope ids: `svgRootId`; for a layer also the id of its markup's first element (an imported layer's group, `image-editor-import.md`).

## What is svgRootId?
- A plain id (`/^[A-Za-z][A-Za-z0-9_-]{0,63}$/`, `pg_image_editor_svg_root_id()`, as `image_draw.php` checks), else ''.
- Tests: `tests/image_editor_canvas_svg_test.php`.
