---
name: image-editor-import
description: Import in the Artifact Canvas's top bar (E31): from this computer or Files, a picture as a picture layer, an SVG as one svg layer with unique ids, Break apart, svg layers painted on a save's canvas
module: image_editor
---

## Where is Import?
- A button before Save in the top bar (`topItems` of `pg_image_editor_artboard.js`) wherever the tools include Select (not on the mini bar or Optimise). Its menu: From this computer (a file picker, pictures and `.svg`) and, with the editor's API and not a callback save (`importApi()`), From the site and A design file (.pptx) (`image-editor-design-file.md`).
- Photo searches in the menu: From Unsplash with the site's Unsplash key on a panel screen (`image-editor-unsplash.md`); Free photos, keyless, opens the Photos mode with the focus in its search (`image-editor-photos-mode.md`).
- From the site: on a panel screen the one picker, kind `canvas_picture` (`picker-site-lists.md`); on a site page in Edit mode the Files list of the Sticker part in a box over the editor (`openImportFiles()`, `this.confirmBox`, so Escape closes it and gives the focus back to the button), searchable, SVG files included (`sticker_files` with `svg: true`).
- A file dropped anywhere on the window (`image-editor-drop.md`) and a paste (Ctrl+V) go through the same `importFile()`, several files in their order (`image-editor-paste.md`).
- An item of this site dropped or pasted by its address becomes a layer as From the site makes it, nothing uploaded again; with a callback save a picture goes through `importFile()` (`image-editor-drop-address.md`).
- The Image item left the rail (owner, 2026-11-04); only "Choose a picture" of a frame or a start box opens its panel (`image-editor-image-panel.md`).

## What does an import make?
- The kind is `M.importKind()`: by the type, by the name where the type is missing or generic. A file it refuses (a PDF, a QuickTime `.mov`) is said in the notice ("{name} cannot be imported: …"), a picture the browser cannot open too ("{name} cannot be opened as a picture.").
- A picture: a picture layer (`addPicture()`, `addFilePicture()`); an animated one a clip (`image-editor-animated-picture.md`).
- A sound file: `soundImport()` (an upload into Files, then a sound at the playhead, `image-editor-sound.md`).
- A video (MP4, M4V, WebM, from this computer or the menu's Video from the site, `Editor.importItems`): a video layer after an upload into Files (`image-editor-clip.md`).
- An SVG: its text goes to the action `svg_import` (`pg_svg_sanitize()`; a file by id with `pg_image_editor_svg_file()`'s gates), then `svgImport()` makes one `svg` layer of kind `g` with `imported: true` and `fileName`: an outer `<g id>` carrying the root's id, an inner `<g transform>` with the view box's matrix and the root's inherited paint. Its box is `M.svgFit()`: 60 % of the visible stage, centred, grown for a small drawing.
- Every id in the file gets the prefix `i<n>-` with the smallest n that clashes with no id of the document (`M.svgIdMap()`); references follow (`M.svgRenameValue()` for href and url(#…), `M.svgRenameCss()` for selectors and url(#…), a colour like `#fff` left alone). Without a root id the file gets `svg`, renamed the same way.

## What does Break apart do?
- In the panel of one unlocked imported layer: the inner group's children as a stand-alone SVG through `svgLayers()`, a layer per element, each placed by the import's matrix times its own (`M.svgPlace()`); one that would skew keeps its own matrix in a `g` as large as the import. The definitions join `doc.svgDefs`; their scope is renamed to `doc.svgRootId`, or the import's scope becomes it. One undo step.

## How does an svg layer reach a PNG?
- The `svg` type has `paint()` and `ready()`: its markup with the document's definitions and root id as an SVG picture (a data URL) of all it draws with the fonts of its words (`image-editor-svg-picture-frame.md`, `image-editor-svg-fonts.md`), drawn through `M.svgMatrix()`. An opened SVG file still saves as SVG (`svgText()`).
- Tests: `tests/image_editor_import_test.php`.
