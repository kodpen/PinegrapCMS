---
name: pasted-text-hunt
description: Bug hunt of text pasted from Word, Google Docs, a web page or an e-mail into the rich text editor and the one-line fields (2026-12-23): what a paste keeps, pictures, colours, wide tables
module: editor
---

## What becomes of text pasted from Word, Google Docs, a web page or an e-mail?
- The rich text editor (CKEditor 4) takes the clipboard's HTML on the panel's fields and on a site page in Edit mode; `assets/js/pg_ckeditor_source.js` holds the house's own handling and `includes/fn/editor.php` its settings.
- The Workspace writing box and the Artifact Canvas have their own paste: `workspace/workspace-editor-smart-paste.md`, `image-editor-paste.md`.

Related: docs/memory/ui/rich-text-overview.md, docs/memory/ui/rich-text-editor-output.md
