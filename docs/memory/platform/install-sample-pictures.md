---
name: install-sample-pictures
description: IB6: a new site from the baseline (a template or "later") gets a "Sample pictures" folder in the File Manager, 13 photos copied from english_default and two Artifact Canvas posters drawn by the server
module: install_samples
---

## What does a new site get?
- A top-level folder "Sample pictures" (`lang()`, public) in the File Manager with 13 photos and, where the server draws, two posters: 15 `files` rows, each with a translated description. Run line: "Added sample pictures to the File Manager", detail "Sample pictures: 15 pictures".
- Only the new path (`install-baseline-path.md`): the classic sample site, a backup, the command line and running sites get nothing. The folder is an ordinary one; nothing refers to its files.

## Where do the photos come from?
- `pg_install_samples_photos()` (`includes/fn/install_samples.php`): 13 files of `data/backups/english_default/files/`, copied at the installation, so the package does not grow. The list and what is left out (portraits, watches, a picture with a word): `install-sample-pictures-list.md`.
- Each takes a name that says what it shows (`sample-city-at-night.jpg`); a file name is an address and is never translated. `get_unique_name()` makes it unique.
- A missing source is skipped (`pg_install_samples_present()`); nothing in the step throws past it.

## How are the posters made?
- `pg_install_samples_poster_doc()` builds an editor document: "Opening" 1200x630 on the city at night (photo, dark veil, bar, three texts), "Sale" 1080x1080 of shapes only (two circles, a bar, three texts, the last with a background). Texts in Roboto, written through `lang()` in the site's language; their boxes are measured with the server's font (`pg_image_draw_font_advance()`).
- A document needs `source` null and a `geometry` object, or `M.canvasOpenDoc()` opens the PNG as a flat photo with no layers (found on the sandbox, fixed in the IB6 PR); `pg_install_samples_doc()` gives both.
- `pg_image_draw_document()` draws it; the PNG is a new files row and the document its first version through `pg_image_editor_canvas_keep(..., true)`, so the Artifact Canvas opens it with its layers and its texts enter the translation store.
- No Imagick, a server that draws no text, a letter Roboto lacks or a right-to-left script: that poster is left out, the photos stay.

## When does it run?
- Owed last step `sample_pictures` (`install-owed-steps.md`), owed when the state's `owed.baseline` is true; `install/index.php` sets it beside the Design step's answers. It runs after the versions, so `file_versions` and the translation tables are there.
- A step run again finds the folder by name and a file by name in it, and adds only what is missing.

## What did the sandbox show? (IB6 PR)
- Through the screen: English and German "later", English with Architecture, Turkish with Clinic and "later": 13 photos and 2 posters each, the template's pages beside them; Turkish names and descriptions in Turkish, German in English (no German keys). The classic site: no sample file. Without Imagick: 13 photos, no poster.
- Tests: `tests/install_samples_test.php`.

Related: docs/memory/platform/install-sample-pictures-list.md, docs/memory/platform/install-baseline-path.md, docs/memory/platform/image-server-draw.md, docs/memory/core/picture-text-translation-store.md
