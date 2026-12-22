---
name: rich-text-overview
description: Start file of the rich text editor (CKEditor 4) memory: which file answers what, from the library and its build to languages, dialogs, output and Source view
module: editor
---

## Which file answers what?
- The library, its version and support, why not CKEditor 5: [[rich-text-editor-library]]. The house's own editor to come: [[rich-text-editor-own]].
- Rebuilding it, house texts, `versionCheck`, iframes: [[rich-text-editor-build]].
- Its languages and what a new panel language needs: [[rich-text-editor-languages]]; Turkish words and the cache stamp: [[rich-text-editor-turkish]].
- Dialogs on a phone and in dark mode: [[rich-text-editor-dialogs]]; on a site page in Edit mode: [[site-editor-dialog-fields]].
- The HTML it writes: [[rich-text-editor-output]]; how addresses are stored: [[rich-text-path-placeholder]].
- Names for screen readers, label clicks, Source view's keys: [[rich-text-editor-names]]; the Source dialog: [[rich-text-source-dialog]].
- Who may browse and upload files: [[rich-text-editor-files]].

## Where is the code?
- `includes/fn/editor.php` (`get_wysiwyg_editor_code()`), `assets/js/pg_ckeditor_source.js`, `assets/js/pg_ckeditor_picker.js`, `assets/lib/ckeditor_4_20/`.
