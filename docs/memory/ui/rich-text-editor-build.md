---
name: rich-text-editor-build
description: How CKEditor 4.22.1 is rebuilt (the CKEditor build workflow, its inputs), the house texts in house-texts.json, versionCheck, iframe_attributes
module: editor
---

## How is the editor folder built again?
- Architect (2026-12-01): CI builds it; no hand-edited editor file. Actions › "CKEditor build" (`.github/workflows/ckeditor-build.yml`, `workflow_dispatch`, input `version`, default 4.22.1). The artifact `ckeditor-<version>` is the folder as shipped: unzip it over `assets/lib/ckeditor_4_20/` (delete what it lacks), commit, open a page editor on a sandbox.
- The folder keeps its name; `pg_ckeditor_timestamp()` makes browsers fetch the new files (`rich-text-editor-turkish.md`).

## What does the build take?
- The `ckeditor/ckeditor4` tag; ckbuilder 2.4.3 (the tag's `build.sh`), SHA-256 pinned, run on the runner's JDK 11 (it needs 15 or lower) with `--skip-omitted-in-build-config`; the shipped `build-config.js` (plugins, moono-lisa, languages: `rich-text-editor-languages.md`).
- oembed 1.18.1 from `w8tcha/CKEditor-oEmbed-Plugin` at commit 29166a9 (the last 1.18.1 one): its built files equal the 4.20.0 ones byte for byte.
- imageresizerowandcolumn 1.0.0 from `.github/ckeditor/imageresizerowandcolumn/plugin.js`: cut once by `.github/ckeditor/cut_plugin.js` out of the shipped 4.20.0 `ckeditor.js`, unedited.
- Why: `download.ckeditor.com`, the add-ons' only download, does not answer from a cloud session or a GitHub runner (2026-12-01); the online builder gives only the paid LTS; npm `ckeditor4` has neither add-on.

## What did the house change in CKSource's files?
- Only texts: an unchanged 4.20.0 build of `build-config.js` against the shipped folder differed, line endings and builder output aside, in `lang/en.js` (1 text) and `lang/tr.js` (26 texts, #9120 and later). The skin CSS and sprite differences are the online builder's flavour of CKSource's own rules, not edits.
- They live in `.github/ckeditor/house-texts.json` (key path, CKSource's text, the house's); the workflow's `apply_house_texts.py` writes them into the build and stops when a built text is neither, so a changed CKSource text is looked at. 4.22.1 added five English texts to tr.js (anchor whitespace error, four versionCheck notices), translated too.
- A Turkish text of the editor is changed in `house-texts.json` and the folder rebuilt, not in `tr.js` by hand.
- `skins/moono-dark/` (third-party, never named) left with 4.22.1; it is on the Clean Up list.

- German, Spanish and French texts (#17667) are there too; an entry list named by a path (`plugins/a11yhelp/dialogs/lang/es.js`) changes a plugin's own language file, piece of text by piece.

## Which settings does the editor get from 4.21 on?
- `pg_ckeditor_safety_config()` (`includes/fn/editor.php`) puts two lines into `software_ckeditor_config`, the config of the panel's fields and of a page region's inline editor.
- `versionCheck: false`: no request to CKSource, no "not secure" notice (4.22 added it; the notice's own flaw, CVE-2024-43411, is fixed only in the paid line).
- `iframe_attributes`: an iframe with no `sandbox` gets `allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation allow-forms`, which a YouTube, Vimeo or Google Maps embed needs; the default (an empty sandbox) stops them. One whose markup already has a `sandbox` keeps it. No `allow-top-navigation`.
- The sandbox is written into the iframe's markup when an editor loads it, so a page saved from 4.22.1 on stores it.
- Letters and new tables: `rich-text-editor-output.md`.

Related: docs/memory/ui/rich-text-editor-dialogs.md, docs/memory/ui/rich-text-editor-library.md, docs/memory/ui/rich-text-editor-turkish.md
