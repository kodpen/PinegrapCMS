---
name: canva-start
description: The Canva start of the New design window (ST6): exported PNG pages uploaded, kept as reference pictures under sketch pages, their colours offered for the variables; no Canva call, no PDF
module: canva_start
---

## What does it do?
- "Canva" in the New design window, between Figma and ZIP file (`pg_designer_start_kinds()`), pane title "Start from Canva pages" and one sentence: the pictures are a model to build on, not layers. No Canva call (`workflow/decisions-made-product-107.md`).
- The pane (`pg_designer_canva_pane()`) holds the drop place; `assets/js/designer_canva.js` draws the rest. A start part like Figma's, loaded by `designer_home.js` on first choice (`pg_designer_start_part_attrs()`), not a bundle.

## How is a picture taken?
- One file a request, multipart to `api.php` (designer › `canva_page`, `pg_canva_store_page()`); `api.php` reads a multipart body's fields as the request. The browser refuses first what it can tell (type by name, the site's single-file limit, more than `pg_canva_max_pages()` = 20); the server checks again.
- Files are taken when dropped anywhere on the pane, not only on the drop place; on the colours card it is only kept from opening in the tab (#16930).
- Server rules: `pg_upload_error_message()`, the kind from the first bytes (`pg_canva_file_kind()`: PNG or JPG; the stored name gets that extension), `getimagesize()`; the size answered as shown, Exif turn applied; then `pg_file_store_upload()` into the file manager's top folder (`pg_canva_folder()`) described "A Canva page, the model of a sketch page".
- A ZIP is refused with its own reason, "Unzip it and add the PNG files inside": Canva downloads several pages as PNG in one ZIP (#16930). The chooser takes `.pdf` and `.zip` only to show their reasons.
- A PDF is refused with its reason: rasterising it needs Ghostscript behind ImageMagick, which runs the PDF's program and a host may lack; nothing here does it.

## What happens to pages the person leaves?
- Architect (2026-11-26, request 2991): an abandoned start deletes what it stored and nothing uses: the bin, the cross on a sent upload, Cancel and the close, by the session's ids (`start-abandoned-cleanup.md`, #11705). Leaving also clears the red rows.

## How are the colours measured?
- `pg_canva_measure()`: GD samples the stored picture over its own size (the upload cap may have shrunk it; hunt 57) to 64 pixels wide (nearest pixels, no edge blends; none over 40 stored megapixels or without GD; see-through pixels, a palette PNG's too, left out), `pg_canva_colors_from_pixels()` boxes them four bits a channel and drops near white, near black and greys (HSL s < .25, l outside .12-.88).
- "Next" sends every page's list to designer › `canva_colors`; an error answer is a red row, not the card's "No colour was found" (#16930).
- `pg_canva_pick_colors()` weighs each picture the same, joins colours closer than 64 ("redmean" distance) and gives at most `pg_canva_max_colors()` = 5. Brand colour is the first, Second colour the next; a press on a swatch changes it. Fonts are never taken: the third row reads "The site's default".

## What does "Create design" do?
- It writes the pages as the sketch to `localStorage` `pg_proto_sketch_new` (a frame a page from x 640, `pic: { src, h }`, h = 480 × height / width, 24 to 20,000) and opens `add_system_style.php?framework=bootstrap5&start=canva` with `&answers={brand, accent}`.
- `?start=canva` sets `sdDesign.autoSketch`: the editor opens the Prototype view with the Sketch switch on (`_sdSketchStart()`) and takes `pg_proto_sketch_new` once (`sketch-new-design-key.md`).
- "Ask me the questions" hands the pane to DV4 (`window.sdStartAsk(pane, href, start, before)`); the questions take brand and accent as first answers.

## Tests?
- `tests/canva_start_hunt_test.php`: the window part in Node on a stand-in pane, more measures (`canva-start-hunt.md`).
- `tests/canva_start_test.php`: the kind, refusals, page name, drop ids, colours, the row and pane, and in Node the sketch and the browser's refusals. Drag order, the opening not run in a browser.
