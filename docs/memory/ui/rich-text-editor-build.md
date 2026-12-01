---
name: rich-text-editor-build
description: How CKEditor 4's custom build is made again (source tag, ckbuilder 2.4.3, the two add-ons), what the house changed in the shipped folder, and the versionCheck and iframe_attributes settings
module: editor
---

## Where does a free CKEditor 4 build come from now?
- Not from the online builder: its download link in `build-config.js` (read 2026-12-01) gives a 4.25 LTS build under the paid Extended Support Model, whatever version the link was made with.
- From the source tag: `git clone --depth 1 --branch 4.22.1 https://github.com/ckeditor/ckeditor4` (git reaches GitHub from a cloud session; codeload archives and the jsDelivr listing answer 403).
- The two add-ons the build names are not in that source: oembed 1.18.1 and imageresizerowandcolumn 1.0.0, from `https://download.ckeditor.com/<name>/releases/<name>_<version>.zip`, copied into `plugins/`.
- The shipped `build-config.js` goes to `dev/builder/build-config.js`; then `java -jar ckbuilder.jar --build ../../ <out> --version=4.22.1 --overwrite` from `dev/builder/`, with ckbuilder 2.4.3 from `https://download.cksource.com/CKBuilder/2.4.3/ckbuilder.jar` (the version the tag's `build.sh` names). The release folder is `<out>/ckeditor`.
- The npm package `ckeditor4` is the standard-all release (all plugins and languages, a different `ckeditor.js`), not this build: use it only to compare files the builder leaves as they are.

## What did the house change in the shipped folder? (read for RE1, 2026-12-01)
- Against the npm 4.20.0 release, line endings aside, the dialogs, `contents.css`, `styles.js`, the moono-lisa dialog CSS and the plugin CSS are CKSource's own.
- `lang/tr.js` and `lang/en.js`: the house's texts (`rich-text-editor-turkish.md`, #9120 and later): carried into a new build's language files by hand, `tests/ckeditor_turkish_texts_test.php` checks them.
- `skins/moono-dark/`: a 2014 third-party skin no code names (`CKEDITOR.config.skin` is "moono-lisa"); a new build leaves it out.
- `plugins/codemirror/`: removed with 2026.11.0, kept out of `build-config.js` already.
- `ckeditor.js`, `skins/moono-lisa/editor*.css`, the icon sprites and the language files depend on the plugin set, so only an unchanged 4.20.0 build of `build-config.js` shows whether the house edited them.

## Which settings does the editor get for 4.21 and later?
- `pg_ckeditor_safety_config()` (`includes/fn/editor.php`) puts two lines into `software_ckeditor_config`, the config of the panel's fields and of a page region's inline editor; 4.20.0 ignores both.
- `versionCheck: false`: no request to CKSource, no "not secure" notice (4.22 added it; the notice's own flaw, CVE-2024-43411, is fixed only in the paid line).
- `iframe_attributes`: an iframe with no `sandbox` gets `allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation allow-forms`, which a YouTube, Vimeo or Google Maps embed needs; the default (an empty sandbox) stops them. An iframe whose markup already has a `sandbox` keeps it as written. No `allow-top-navigation`.
- The sandbox is written into the iframe's markup when an editor loads it, so a page saved after 4.21 stores it.

## What happened to RE1's build?
- The session's permission check refused running the downloaded ckbuilder jar, so RE1 (#12600) carries the settings and this list, and the folder stays 4.20.0 until a session or the owner runs the steps above (`plans/rich-text-editor-update.md`).

Related: docs/memory/ui/rich-text-editor-library.md, docs/memory/ui/rich-text-editor-turkish.md
