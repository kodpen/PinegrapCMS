---
name: canvas-drop-layers-screens
description: Plan canvas-drop-layers in words: the Artifact Canvas's drop sign, when it shows, where a dropped layer lands, how an address is taken (CD2) and the words of each refusal
---

## What does the window show while something is dragged over it?
- A node `div.pgie-dropsign`, the last child of `div.pgie-body` (which gets `position: relative`): `position: absolute; inset: 0`, above the rail and the panel, `pointer-events: none`. The window itself takes the drop.
- Its veil: `color-mix(in srgb, var(--pgie-sel) 7%, transparent)`. The stage is never covered: where the item lands stays in sight.
- Its frame (`::before`): 6 px inside the body, 2 px dashed `--pgie-sel`, corner 12 px.
- Its card `div.pgie-dropcard`: 24 px from the top, centred, one row: the download icon (20 px, `--pgie-sel`), the sentence (14 px, weight 600), then after a 1 px `--pgie-line` rule the kinds (13 px, `--pgie-muted`). Padding 10 px 16 px 10 px 12 px, gap 10 px, corner 12 px, fill `--pgie-surface`, a 1 px ring of `--pgie-pline` and `--pgie-shadow`.
- Words: "Drop to add as a layer" (Katman olarak eklemek için bırakın) and "Pictures, SVG, video or sound" (Görsel, SVG, video ya da ses).
- Over a photo frame the frame takes a 2 px `--pgie-sel` line and the sentence reads "Drop to fill the frame" (Çerçeveyi doldurmak için bırakın).
- Both themes by the tokens; no colour of its own.

## When does it show?
- From the first `dragenter` of a drag the window takes (`M.dropTakes()`: `Files`, from CD2 an address too) until the drag leaves the window, is dropped or ends. Enters and leaves are counted; no timer.
- Not while saving, with a box open, in the Languages view, or for text dragged from a page.
- Not on a touch screen, where nothing is dragged in: Import and paste stay.
- The card's sentence is said once through the editor's live region.

## Where does a dropped layer land?
- On the stage: a picture centred on the pointer, at most 60 % of the visible stage as today, moved back inside the visible stage where it would pass its edge.
- Several pictures in one drop: each next one 24 px right and down, in the files' order; the last one is selected.
- Anywhere else in the window: the middle of the visible stage, as Import.
- On a photo frame: the frame is filled, as today.
- A video and a sound: as Import (a sound at the playhead).
- One undo step a file, as Import.

## How is an address taken? (CD2)
- `M.dropAddress()`: the address from `text/uri-list`, else the first picture, video or sound of `text/html`, else a `text/plain` that is one address. A paste whose clipboard holds only such an address goes the same way.
- Same site: a new action `site_file` of the editor's API (module `includes/fn/image_editor_drop.php`) turns the address's path into a `files` row by the gates of From the site, Video from the site and the sound list, and answers id, name, address, kind and size.
- By kind: a picture through `addFilePicture()` (it keeps the file's address and id), an SVG through `importSvgRequest({ file_id })`, a video and a sound as their site lists make them. Nothing is uploaded again.
- With a callback save (no editor's API): a same-site picture is read with the person's own session and goes through `importFile()`; a video or a sound is refused in today's words.
- Another site's address: nothing is fetched; the notice below.

## What is said when something is not taken?
- A refused type, a picture or a video the browser cannot open, a video or a sound with no Files: today's notices, unchanged.
- An address of another site: "This item is on another site: copy it and paste it here, or save it and drop the file." (Bu öğe başka bir sitede: kopyalayıp buraya yapıştırın ya da kaydedip dosyasını bırakın.)
- A site address with no file behind it and a file the person may not read: "Sorry, we could not find the file.", the same words for both.

Related: docs/memory/plans/canvas-drop-layers.md
