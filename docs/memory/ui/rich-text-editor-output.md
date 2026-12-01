---
name: rich-text-editor-output
description: How the rich text editor (CKEditor 4) writes its HTML: letters as typed (entities off), a new table 100% wide without a border (dialogFieldsDefaultValues applied in JS)
module: editor
---

## How are letters stored?
- As typed. `pg_ckeditor_output_config()` (`includes/fn/editor.php`) puts `entities: false` into `software_ckeditor_config`, the config of the panel's fields, a visitor's rich text field and a page region's inline editor.
- `&amp;`, `&lt;`, `&gt;` and `&nbsp;` are still written (CKEditor's `basicEntities`), and attribute values are still escaped.

## What was the symptom?
- CKEditor's default (`entities`, `entities_latin`) wrote ç, ö, ü, the apostrophe and marks such as € and ’ as `&ccedil;`, `&ouml;`, `&uuml;`, `&#39;`, `&euro;`, `&rsquo;`, while ş, ğ and ı stayed as they are: "Çiçekçi" was stored as `&Ccedil;i&ccedil;ek&ccedil;i`. A catalog search for "çiçek" or "kitap'ın" (`LIKE` on `full_description` and `details`) missed the product.
- Found by the rich text editor bug hunt (2026-12-01). Rows saved before keep their entities until they are saved again; no migration rewrites them.

## How does a new table come out?
- `width: 100%`, `border="0"`, no `cellspacing` or `cellpadding`: the config's `dialogFieldsDefaultValues` (`{dialog: {tab: {field: value}}}`). It is no CKEditor 4 setting; a `dialogDefinition` listener in `assets/js/pg_ckeditor_source.js` writes each value into the field's `default`.
- Symptom before: the values were never read; a new table was `width: 500px` with border, spacing and padding 1 and ran off a phone screen on the site.

## How is it checked?
- `tests/ckeditor_output_config_test.php` (the setting is printed), `tests/ckeditor_dialog_defaults_test.php` (the listener in Node with a stand-in CKEDITOR). On a sandbox: the product screen's Details, `getData()` after `setData()`'s callback, and a table inserted from the dialog.

Related: docs/memory/ui/rich-text-editor-build.md, docs/memory/ui/rich-text-editor-turkish.md
