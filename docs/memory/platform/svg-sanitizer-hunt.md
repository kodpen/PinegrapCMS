---
name: svg-sanitizer-hunt
description: Bug hunt of the SVG sanitizer and its callers (2026-12-18, #16239): what was fixed, what read clean, what was left
module: svg_sanitize
---

## What was fixed?
- The designer's svg node let `<base>`, `<meta>`, `<link>` and page HTML through: `designer/svg-node-html-breakout.md`.
- `pg_svg_sanitize()` dropped `<switch>`, `<a>`, `<textPath>`, inner `<svg>` and pixel filter primitives with all they drew: `svg-sanitizer-drawings-kept.md`.
- A compressed .svgz was sent without `Content-Encoding: gzip`: `get-file-served-types.md`.

## What read clean?
- `pg_svg_sanitize()` against: `<script>` in other namespaces or letter case, `on*` in any form (attributes are an allowlist), `javascript:`/`data:` in href, xlink:href, `<use>`, animations (dropped), `foreignObject`, `<style>` with `@import`, `@font-face`, `url(javascript:)`, `cursor:url()`, a DOCTYPE or entity (also hidden in UTF-16), CDATA in a sheet, `xml:base`, markup in `<title>` text (escaped on output).
- A quote left open in a sheet's declaration (`font-family:"}`) can make the browser swallow later rules, never unscope them: the output's braces and selectors are all the sanitizer's own.
- Callers that sanitize before keeping: Workspace canvases (`canvas_svg.php`, `canvas_edit.php`, `canvas_split.php`), the Figma start (`pg_figma_store_picture()`), the server drawing (`image_draw.php`), the image editor's opens and saves.
- Files uploaded to the File Manager or by the API are kept as uploaded and served with `Content-Security-Policy: sandbox` and nosniff (get_file.php) or as an attachment from the object store; Workspace refuses svg and svgz uploads, Evernote imports included (`ws_upload_refused()`). Shipping label SVGs are shown only as an image.

## What was left?
- A sheet rule naming another file's prefix (`.pgsvg-<ten hex>-x`) stays unscoped, so one sanitized drawing can restyle another on the same page; kept so that a sanitized file comes through unchanged. Styling only, no script.
- The designer svg node's `<style>` applies to the whole page (styling only); the node is cleaned, not rebuilt.
