---
name: image-editor-head
description: The Artifact Canvas's top bar is the shared document head (#12304): what it puts in each place, its state, the slot, the icon hook, the words, the head's styles in the canvas's own stylesheet
module: image_editor
---

## What draws the canvas's top bar?
- Since #12304, `pgDocHead.build()` (rule `document-head.md`, code `document-head-part.md`), called by `Editor.prototype.buildHead()` in `pg_image_editor.js` `build()`. The root keeps the class `pgie-top`, so the bar's phone rules (`image-editor-send.md`) still hold.
- Left to right: the rose tile with the Design Canvas's icon, the file's name (not renamable: the head gives no new ability), "W × H px" (`renderMeta()` calls `head.setMeta()`; the first thing a short row gives up, see below), the state; Undo and Redo; the slot; then the Save split button as the main node (`renderSave()` unchanged), Help, Full screen, Close. Close moved from the left end to the right; on a phone it is Back at the left.
- The mini bar (a call with `tools`) has no Undo or slot in the head: its own Undo and Redo stay in the mini bar; Close is labelled "Cancel".

## What is in the slot?
- `Editor.topItems` in part order: Versions (count), Import, Data, Languages, Save animation, Present. Under 640 px the head moves the slot into its ⋯ menu after Undo and Redo, each a row with its icon and words (`document-head-slot-in-menu.md`).

## What does the state show?
- `showState()`: "Saving…" while a save or a send runs (`setSaving()`), "Unsaved changes" once the document differs from the opened one (`settleDirty()`), else nothing. Close still asks in the canvas's own confirm while there are changes.

## Which handles do the parts use?
- `this.undoBtn` / `redoBtn` are the head's buttons (the mini bar's own in mini), `this.fullBtn` the head's grow button (class `pgie-fullbtn`, hidden under 768 px), `this.closeBtn` / `this.backBtn` stay working in `fail()`, `this.nameEl` the head's name: write it with `this.head.setName()`, never `textContent` (the tooltip and aria-label follow the setter).

## How does it work on a site page?
- `pg_doc_head.js` rides in the canvas's bundle (`pg_image_editor.min.js`, after `pg_google_fonts.js`); its words come as `config().docHead` (`pg_doc_head_words()` in `pg_image_editor_config()`), passed as `words`.
- The head's look is repeated in `pg_image_editor.src.css` ("Top bar") under `.pgie`, in the canvas's colours: site pages and the designer have no panel stylesheet. The rules are not layered, so on a panel page they win over the panel's `@layer custom` block.
- Icons: `options.icon` (`headIcon()`) maps the head's Bootstrap Icons names to the canvas's SVG set (`arrowleft`, `dots` were added) and draws the tile from `config().brandIcon`; a site page may have no icon font.

## What does the bar give up where its row is too short?
- `fitHead()` (#22648) measures, on every change of the row's or a part's width, and stops at the first step that fits: the size (`pgie-top--nosize`; the foot bar shows it), the state's words (`--nostate`; the dot, its title and the read-out stay), the words of the slot's buttons (`--glyphs`). It fits when nothing overflows the name's side and the name keeps 90 px.
- A width in a media query cannot tell: the slot grows by Versions and Languages, the words by the language and the state. The size lay over Undo and Redo at 834 px (#16231) and, windowed in Turkish, still from 992 to 1,200 px (#22644).
- The classes act from 640 px up; under it the head has its phone rules. With every button in the slot the name is still cut short under some 900 px windowed.

## How does Import's own menu show on a phone?
- Inside the ⋯ menu, a line of its own under the slot's buttons, never cut (#17536): `document-head-slot-in-menu.md`.

Tests: `tests/image_editor_head_test.php`, `tests/image_editor_keys_behind_test.php` (the steps).
