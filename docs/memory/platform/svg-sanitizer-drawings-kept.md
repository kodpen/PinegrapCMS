---
name: svg-sanitizer-drawings-kept
description: Drawing elements pg_svg_sanitize() keeps since #16239 (switch, a as g, textPath, inner svg, pixel filter primitives) and the files that lost their drawing before
module: svg_sanitize
---

## Which elements did the sanitizer drop with all they drew, and what now?
- An element off the allowlist goes with its children (`pg_svg_sanitize_copy()`), so a wrapper took the whole drawing with it. Since #16239:
- `<switch>` is kept: Illustrator files saved with editing capabilities wrap the drawing in `<switch>` beside a `foreignObject` (dropped); the file came out empty.
- `<a>` becomes a `<g>` with its common attributes (transform, style); `href`, `xlink:href` and `target` go. Linked shapes and text vanished before.
- `<textPath>` is kept with `href`/`xlink:href` to an id of the file only, `startOffset`, `method`, `spacing`, `side`, `textLength`, `lengthAdjust`. Round logo text came out as an empty `<text/>`.
- An inner `<svg>` (a placed viewport) is kept with the root's attributes; its id is renamed like any id but the root's.
- Filter primitives that only compute pixels: `feTurbulence`, `feDisplacementMap`, `feMorphology`, `feComponentTransfer` with `feFuncR/G/B/A`, `feConvolveMatrix`, `feTile`, `feDiffuseLighting`, `feSpecularLighting`, `feDistantLight`, `fePointLight`, `feSpotLight`; `lighting-color` is a kept property. A filter with one of them drew differently or not at all.

## What stays out?
- `feImage` (it fetches a picture), `foreignObject`, scripts, animations, `<a>` addresses: `ui/image-editor-svg-sanitize.md`.

Tests: `tests/svg_sanitize_test.php` (`test_svg_sanitize_keeps_*`).
