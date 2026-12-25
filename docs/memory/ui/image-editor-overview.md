---
name: image-editor-overview
description: The Artifact Canvas (code name image editor) as a whole: what it is, the decisions that bind it, browser or server, the document in rotated space, which file holds each part
module: image_editor
---

## What is it?
- One editor everywhere (replacing a bundled one, #4609): photo work, marking, redaction, vectors and SVG, a blank canvas sized as an artboard, animation, presentations (`canvas-presentation-doors.md`), optimisation on save.
- On screen it is the Artifact Canvas ("Yapıt Tuvali", owner 2026-11-20, `workflow/decisions-made-panel-10.md`), with its own icon (`design-canvas-icon.md`); code names keep `image_editor`.
- A core `<dialog>` with a full-screen button, opened anywhere by one call (`pgImageEditor.open()`, alias `window.openImageEditor()`); a caller may limit tools to a floating mini bar (`ui/image-editor-modal.md`, `image-editor-callers.md`).
- Texts and shapes stay editable: a save keeps its document in `file_versions`; reopening edits layers, not pixels.

## Which decisions bind it?
- Owner, 2026-10-31 (`workflow/decisions-made-product-14.md`, `-15.md`, `decisions-made-schema-7.md`): own code, no engine; core modal with full screen; callable with a tool subset; labels through `lang()`; work on the server where it is efficient, else in JS; a versions table (the original plus the last 10 saves); optimisation inside; ready-made shapes and corner rounding; artboard sizing; "New image" opens the canvas; a redacted save keeps no metadata; the live site's edit button for signed-in editors only.
- Owner, 2026-11-01 (`decisions-made-product-16.md`): layers animate and save as GIF, APNG, WebP, MP4 or WebM (`image-editor-animation.md`).
- Owner, 2026-11-03 and -04 (`decisions-made-product-29.md`, `-27.md`): the new tools (sticker change, outlines, scissors, shape builder, warp, free deformation, area selection, select subject with an own algorithm and no model); the Fotoğraf and Vektör rail groups (`image-editor-rail.md`); the picture as the bottom layer; Import; a context menu; video editing inside the editor (`image-editor-animation.md`, `image-editor-clip.md`).
- Owner, 2026-11-16 and -20 (`decisions-made-product-69.md`, `-80.md`): Follow, groups, Attach to (`image-editor-follow.md`, `-groups.md`, `-attach.md`).

## Who does what, the browser or the server?
- The browser does all interaction and preview, draws the overlay at output size into a transparent PNG, and the colour step on a host without Imagick.
- The server works on the original's pixels: the browser sends the recipe and the overlay, never the result, so a 48 MP photo is edited on a preview and rendered at full size (`platform/image-editor-save.md`). Preview and engine read the same colour matrix and gamma, held by a test (`image-editor-adjust.md`).
- The editor never has the server rasterise SVG (GD cannot; Imagick often lacks it): an SVG is kept as sanitized markup (`image-editor-svg-sanitize.md`, `-svg.md`). An agent's canvas is the exception (`platform/image-server-draw.md`).

## What is the document?
- JSON: source (file id, size), geometry (turns, flips, straighten, crop, output size), adjustments, filter, frame, artboard, layers, motion and scenes.
- Layers live in rotated space (after quarter turns and flips, before straighten and crop): a text stays upright and a crop never moves a layer; the picture alone takes the full transform. One path builder gives the `d` string that both the SVG view and the export draw; text has one line layout for both.
- The document refuses inline pixel data and a size over 1 MB; an inserted picture is its own `files` row referenced by id (`image-editor-versions.md`).

## Where is each part?
- A tool's files and hooks: `image-editor-parts.md`; core, loader, labels: `image-editor-modal.md`; keys: `image-editor-keys.md`, `-access.md`; touch: `-touch.md`; Studio button: `designer/image-editor-tool.md`; .pptx: `image-editor-design-file.md`; ready content: `image-editor-content.md`; modern looks: `image-editor-modern-looks.md`. Assistant: `image-editor-assistant.md`, `-assistant-steps.md`.
