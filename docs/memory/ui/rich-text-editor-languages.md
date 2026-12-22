---
name: rich-text-editor-languages
description: Which languages the rich text editor (CKEditor 4) speaks: a lang file per panel language (de, en, es, fr, tr), what a new panel language needs, the house's German, Spanish and French texts
module: editor
---

## Which languages does the editor have?
- German, English, Spanish, French and Turkish (`assets/lib/ckeditor_4_20/lang/`, #17667). French ships before the panel offers it, so its step needs nothing here.
- `get_wysiwyg_editor_code()` sets `CKEDITOR.config.language` to the page's language. The bundle asks only for a language in `CKEDITOR.lang.languages`, which the builder writes from `build-config.js`: a file copied into `lang/` without a rebuild is never loaded, and any other language falls back to English.
- Symptom before: on a Spanish or German panel the toolbar, tooltips and dialogs stayed English; the build named only en and tr.

## What does a new panel language need?
- Its code in `build-config.js` (`languages`), the build run again (`rich-text-editor-build.md`), its house texts in `.github/ckeditor/house-texts.json`. `tests/ckeditor_languages_test.php` fails while a language of `pg_software_language_catalog()` has no file, is not named in the bundle, or keeps an English text outside the test's list.
- The Alt+0 help and the Special Character names (`plugins/a11yhelp`, `plugins/specialchar`) ship in every language already.
- The picker's buttons (Page…, File…, Picture…) and the Source line are panel texts (`lang()`, the pack).

## Where do the files come from, under which licence?
- From the official source of the version shipped: `ckeditor/ckeditor4`, tag 4.22.1; Media Embed's texts from its add-on, oembed 1.18.1. GPL, LGPL or MPL, as the editor (`LICENSE.md` in its folder).

## What did the house change in German, Spanish and French?
- Texts left in English (Spanish colours, table header cells, file format notices), wrong ones (Spanish "Top Position" said right, French "Upload" said download, German table height said width), closed video services, "tú" and "du" made formal, and the pack's words (Enlace, Ancla, Subir, Téléverser, Wiederholen).
- Kept short on purpose: the Link and Image dialogs' first tab ("Información", "Informations") and "not set" (`<ohne>`, `<ninguno>`): longer ones pushed the last tab out of the dialog and were cut in the 90 px Alignment list.
- Spanish keeps CKSource's capitals inside a label ("Propiedades de Imagen").

Related: docs/memory/ui/rich-text-editor-build.md, docs/memory/ui/rich-text-editor-turkish.md, docs/memory/core/software-languages.md
