---
name: custom-form-picture
description: The "Picture choice" form field (kind picture, board N5): tiles of a picture and a text, One or Several, the Options panel's "Picture" cell, the option's text as the stored answer
module: custom_form_kind
---

## What does a "Picture choice" store?
- Kind `{"is": "picture"}` in `form_fields.rules`, on a radio group ("One") or check boxes ("Several"); no other key. Drawing: board N5 of `form-new-fields-drawing.md`; built by FF5 (`custom-form-surveys.md`).
- Stored: the chosen option's text (texts for Several, as any check box group). The save makes each option's value its text (`pg_cf_picture_options()` through `pg_cf_kind_options()` in `_pg_cf_controls()`); an option without text, or a second one with the same text, is left out. Texts: plain, one line, at most 200 characters (`pg_cf_picture_text_clean()`, twin `_cfPictureTextClean()`).
- The pictures are markup only (each tile's Image element), not in the kind: Submitted Forms, the export, the mails and the API show the text.

## What is its markup?
- Palette item "Picture choice" (`CF_PALETTE.picture`, after "Ranking"): `fieldset > legend + div.pg-picture[data-pg-picture]`, each option a `div.pg-picture-opt` holding `input.btn-check[value=text]` and `label.pg-picture-tile[for]` with `div.pg-picture-frame` holding the designer's Image element (`content`, `contentType: image`, `aspectRatio: 4x3`) and `span.pg-picture-text` (`_cfPictureBlock()`).
- It starts with Option 1 to 3 and no pictures: the canvas shows the Image placeholder, the site `no-image.svg`.
- The kind sits in `_cf.rules.kind` of the first input.
- Why the Image element: the canvas draws a semantic `<img>`'s address only from a binding, so a plain `<img>` showed empty there; the Image element is drawn the same on the canvas and the site, and a double-click on it opens the picker too.
- An option box is a block of the Options panel (`_sdCheckBlocks()`): a new option is a copy of the first, its picture emptied.
- `pg_cf_picture_option($box)` reads an option's text and picture from its box (an Image element or an `<img>`, `pg_cf_picture_is_image()`), the PHP twin of the panel's read.

## Which panel rows does it have?
- Form Field: "Choose" (One, Several) turns every input of the row into a radio or a check box; One keeps one default and puts `required` on every radio.
- Options: each row is "Picture" (a thumbnail button opening `pgEditorPicker.image()`, the site's media picker), the text, the default star and ×. No value box and no bulk edit: the text is the value; renaming it moves a rule's answer with it (`_cfMoveRuleAnswers()`). `_sdApplyChoiceToBlock()` writes the text under the picture, the picture's address and its alternative text (the text).

## How is it drawn?
- `pg_cf_picture_css()`: three tiles a row, two under 576 px; the picture 4:3 cut to fill; the chosen tile a 2 px primary frame (border and a 1 px shadow) and a tick at its corner; keyboard focus an outline; the theme's colours, so it reads in dark too. The canvas has the same text in `IFRAME_CSS` (a test compares them), with wrapper rules so a default option shows its frame.
- Site: `pg_cf_picture_draw()` (in `pg_cf_apply_field_bindings()`) sets each input's value and each picture's `alt` to the option's text from the markup, so what is sent is what the save stored. The custom form widget adds `pg_cf_picture_assets()` (the stylesheet, no script) once a page when the output has `data-pg-picture`.
- A check box group loses `required` on the site and the server checks one is ticked, as for any check box group (`custom-form-render.md`).

Related: docs/memory/designer/custom-form-kind.md, docs/memory/designer/form-new-fields-drawing.md, docs/memory/designer/custom-form-surveys.md
