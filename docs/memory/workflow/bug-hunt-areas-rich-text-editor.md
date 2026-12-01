---
name: bug-hunt-areas-rich-text-editor
description: Bug hunt of the panel's rich text editor after its update to CKEditor 4.22.1 (2026-12-01): three faults fixed, what was read and opened on a sandbox and found clean, what was not reached
---

## What was read?
- Memory: `ui/rich-text-editor-*.md`, `ui/rich-text-path-placeholder.md`, `ui/rich-text-source-dialog.md`, `ui/picker-editor-bridge.md`, `designer/rich-text-profiles.md`, `designer/custom-form-rich-text.md`, `ui/unsaved-changes-guard.md`.
- Code: `get_wysiwyg_editor_code()` and the helpers beside it (`includes/fn/editor.php`), `assets/js/pg_ckeditor_source.js`, `assets/js/pg_ckeditor_picker.js`, the dialog rules in `backend.src.css` and `livesite.src.css`.

## What was fixed? (one commit each, its test first)
- Turkish letters stored half as entities (`&Ccedil;i&ccedil;ek`, `kitap&#39;ın`): a catalog search for the word missed the product. `entities: false` (`ui/rich-text-editor-output.md`).
- A new table 500 px wide with a border: `dialogFieldsDefaultValues` was never read; now applied on `dialogDefinition` (`ui/rich-text-editor-output.md`).
- Dialogs past a 390 px screen: Special Character 430 px wide, the Link dialog's fourth tab cut off, the OK/Cancel footer half width (`ui/rich-text-editor-build.md`).

## What was opened on the sandbox and read clean?
- Product screen (four editors), a form field's Information, a custom form page's two messages, a site form with three rich text fields: 1440 and 390 px, light and dark; no script error, no page wider than the screen.
- Every toolbar dialog (Link, Image, Table, Find, Media Embed, Special Character, Anchor), Maximize, Source mode with the code editor, the four drop-down lists: all inside the screen after the fix.
- Saving: text typed in wysiwyg and in Source mode both stored through "Save and Continue Editing"; no editor dirty on load (also with old rows holding entities); the unsaved-changes guard asks after typing in an editor.
- Paste: Word (bold, a bulleted list, Turkish letters) and Google Docs come in as lists and spans; a site page in another language falls back to English texts (only en and tr ship) without a request failing.
- Links written by Page…/File… addresses keep the relative address, with protocol cleared; an existing site link reopens as written.

## What was left as it is?
- A paste from a web page keeps `onclick`, `onerror` and `<script>` (the content filter is off, `allowedContent: true`): a staff editor may write the same in Source view (`ui/rich-text-editor-library.md`); site output of visitor HTML is filtered.
- `mailto:` typed into the URL field with the protocol `http://` becomes `http://mailto:…`: CKEditor's own link dialog; the Link Type "E-mail" writes it right.
- The white editing page in the dark theme: open look work (`ui/look-open-work.md`).
- The Image dialog on a phone is tall (996 px) and scrolls; its Alignment list is clipped. CKEditor's own layout, not changed.

## What was not reached?
- The Image dialog's Upload tab in the browser (the scripted file post did not start); the endpoint has `tests/editor_add_file_upload_test.php`.
- A site page in Edit mode (inline regions) was not opened; the site dialogs were checked on the form page.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/rich-text-editor-output.md, docs/memory/ui/rich-text-editor-build.md
