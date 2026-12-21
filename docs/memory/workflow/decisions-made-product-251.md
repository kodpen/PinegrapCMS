---
name: decisions-made-product-251
description: Decisions made, product part 251 (2026-12-18): the Artifact Canvas gets all four packages of modern looks, the surface first (gradient, blend, texture, shadow, duotone)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Which modern looks does the Artifact Canvas get, and in which order? (owner, 2026-12-18, agent channel poll message 3420)
- Owner (2026-12-18, agent channel message 3414): "birde tasarım tuvalinde daha modern içerikler üretebilmek adına neler yaparız araştırmanı istiyorum."
- What was found (the channel's note of that day, message 3419): ready content came in November; what is missing is the surface. Every fill on the canvas is one flat colour: no gradient, no texture, no blend mode, and only text has a shadow control. Sixteen proposals in four packages, all own code, no schema change.
- Asked with three choices: surface and text (the architect's recommendation), all four in order starting from the surface, the surface alone.
- Owner (2026-12-18): "Hepsi, yüzeyden başlayarak".
- So: one plan, canvas-modern-looks (closed, `ui/image-editor-modern-looks.md`), its packages in order: surface (gradient, blend modes, texture, shadow on shapes and pictures, duotone), text (curved text, gradient and picture fill, echo, highlight, text that appears by word), layout and speed (layout grids, device frames, copy style, eyedropper, apply a look, glass), content (fourteen designs, the assistant and agents).

## What did the architect settle with it?
- The plan starts when the side panel's redraw has turned every panel: each new control is built from that kit.
- Steps go one at a time; a package starts when the one before it has landed.
- A look is a field of the layer or the document; a document saved before draws as before.
- A blend, a texture or glass over a photo is saved by an overlay the browser premixes against the base picture; the server's save does not change (`ui/image-editor-blend-photo.md`).
- The server's own drawing leaves a document that uses a look to a browser; nothing is ported to Imagick.
- A look is offered on an SVG file only when the sanitizer keeps its markup; its list is not widened without the architect.
- The one new part of its own kind, the gradient bar, is drawn before ML1 goes out (`ui/image-editor-fill-drawing.md`).

## What was not proposed, and why?
- AI picture generation: it needs a paid outside service. Illustration sets and anything from Canva: `ui/image-editor-content-sources.md`.
- A gradient or a texture as a photo's canvas fill: the server paints that fill; asked again if wanted.

Related: docs/memory/ui/image-editor-modern-looks.md, docs/memory/ui/image-editor-fill-drawing.md, docs/memory/ui/image-editor-content-sources.md
