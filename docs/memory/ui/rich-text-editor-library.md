---
name: rich-text-editor-library
description: The rich text editor library the package ships (CKEditor 4.22.1; TinyMCE 3 gone), why CKEditor 5 was not taken, what the end of CKEditor 4's free support means for this build
---

## Which libraries ship? (2026.11.0)
- CKEditor 4.22.1 (#12600), one copy: `assets/lib/ckeditor_4_20/`, a custom build (`build-config.js`) with no sample pages, built by CI (`rich-text-editor-build.md`). The editor of rich text fields, and inline on a site page in Edit mode (`frontend.src.js`).
- TinyMCE 3.5.10 (the "Previous" editor) left the package with RE2 (#12641): `get_wysiwyg_editor_code()` draws CKEditor whatever `page_editor_version` holds (the column stays, read no more), and a site page in Edit mode always edits its regions inline. Its folder is on the Clean Up list, so the Security Scan reports a copy left on an upgraded site as `file_php_retired`.
- The old edit-region dialog (`software_open_edit_region_dialog()`, `#software_edit_region_dialog`) has no caller left since RE2, which kept it.
- CodeMirror 5 left the package with 2026.11.0: Source view and every code box run the code editor (CodeMirror 6, `window.PgCodeEditor`). Its three old folders are on the Clean Up tool's list (`includes/fn/files.php`): an upgraded site holds them until Clean Up is run.
- The released branch (`main`) holds two CodeMirror 5 folders and CKEditor's codemirror plugin until 2026.11.0 is released: an audit that reads `main` reports "several copies".

## Why not CKEditor 5?
- Owner (2026-11-30, the architect's window): "ckeditor güncel sürümüne geçmeme 2 sebebimiz vardı codemirror desteklemiyor ve html yerine js ile çıtkı veriyor".
- As the architect reads it: CKEditor 5 keeps the text in its own model and writes the HTML again from it, so markup a designer, a template or Source view wrote is not kept as written; and its source view is not the code editor.
- A third ground (architect, 2026-11-30, not a lawyer's reading): its free licence is GPL 2 or later only, with a "Powered by CKEditor" mark; the package is MIT with the editors' licence (`core/artifacts-family-licence.md`). CKEditor 4 is offered under GPL, LGPL or MPL.
- The first ground holds for every editor with a document model: none takes a page region's free HTML.

## What does the end of free support mean for this build? (read 2026-11-30)
- The free line ended on 2023-06-30; 4.22.1 is its last version. 4.23.0-lts and later are paid, and the paid line's end is given as December 2026 (a Drupal page says 2028; not confirmed): buying it is no path.
- Free and not taken yet: CVE-2023-28439, fixed in 4.21.0 (the IFrame dialog and Media Embed, an editor on an element that is not a textarea). The build has the `iframe` plugin and inline editors: in reach by its parts, not tried on a screen.
- Fixed in the paid line only: CVE-2024-24815 (4.24.0; gets around the content filter, which is off here), CVE-2024-24816 (sample pages with the preview plugin; none shipped), CVE-2024-43407 (Code Snippet GeSHi; not shipped), CVE-2024-43411 (the version notice 4.22 added; gone with `versionCheck` off).
- The boundary is the server: the editor's content filter is off (`allowedContent: true`), a visitor's rich text goes through `pg_sanitize_rich_text()` when stored and printed (`designer/custom-form-rich-text.md`), and a page editor may write markup in Source view.
- So the debt is the years ahead, no fix for what is found next.

## What was done? (2026.11.0)
- RE1 (#12600): 4.22.1, same plugins and house changes, `versionCheck` off (no request to CKSource), `iframe_attributes` set for map and video embeds.
- RE2 (#12641): the "Previous" editor left (`workflow/decisions-made-product-129.md`); "Write with AI" speaks to CKEditor only.

## What is planned?
- What follows CKEditor 4: the house's own editor, after the launch (`rich-text-editor-own.md`). Dropping the `page_editor_version` column is a schema change nobody asked for.

Related: docs/memory/ui/rich-text-editor-own.md, docs/memory/ui/settings-appearance.md, docs/memory/designer/custom-form-rich-text.md
