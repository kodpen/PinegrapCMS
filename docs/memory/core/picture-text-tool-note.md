---
name: picture-text-tool-note
description: The Text tool's note "Text layers are translated into the site's other languages.": when the Artifact Canvas shows it, when it does not and why, where the target languages are read
module: image_editor
---

## When does the Text tool say that its texts are translated?
- Its panel shows "Text layers are translated into the site's other languages." under the note on adding or editing a text, as a second `.pgie-note`, when the site has a target language written left to right (`textLanguages` of `pg_image_editor_config()`) and the Save keeps the words for the translation (`M.textsTranslated()`).

## Where is it not shown?
- A right-to-left language alone: such a picture is never drawn (`picture-text-overview.md`).
- A Workspace canvas or note (save mode `url`) and a caller with a callback: their words enter no translation (`picture-text-translation-store.md`).
- A photo saved as a copy (no right to write over it, an animated picture): a copy keeps no document. A canvas's copy keeps its own.
- A presentation (`.pptx`, a new canvas of two scenes or more): no page shows it as a picture.
- An SVG file: its words are drawn into the SVG, and the page pass takes no `.svg`.

## Why is the Languages list not what it reads?
- `picture_languages` answers no language for a picture without words, and a new canvas has no file to ask for: the note is needed there first. The config reads the site's languages once a request (`pg_tr_languages()`), which a site with none answers without loading the translation files.

## Where is it tested?
- `tests/picture_text_tool_note_test.php`: the save cases, a site of one language, the label.
