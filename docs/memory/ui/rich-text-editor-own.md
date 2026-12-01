---
name: rich-text-editor-own
description: The house's own editor that follows CKEditor 4 (owner 2026-11-30, after the launch): what exists today, the shape the architect proposes, what makes it costly, what comes first
---

## What did the owner say?
- `workflow/decisions-made-product-129.md`: the house writes its own editor after the launch, beside CKEditor; AI features in it; used across Pinegrap (notes, Markdown files); perhaps one editor whose tools change with the place it is used in.

## What exists today?
- The Workspace writing box (`assets/js/workspace_editor.js`, about 8,000 lines, `window.PGWsEditor`): the channel's, a note's and a task's box. Marks are made on the nodes, never with `execCommand`; one toolbar builder, undo, find and replace, lists, autoformat, smart paste, IME guards (`workspace/workspace-editor-toolbar.md` and the files beside it). It stores a light markup and writes HTML for an e-mail's body (`workspace/mail-html-written.md`).
- The designer's in-place text editing on the canvas (`designer/designer-inline-text-editing.md`).
- CKEditor 4 for free HTML: page regions in Edit mode and rich text fields (`rich-text-editor-library.md`).

## Which shape does the architect propose? (2026-11-30, not decided)
- One core grown from the writing box, not a third editor: the nodes are the text, and each place gives a profile: the marks and blocks it allows, the tools it shows, how the text is stored (the light markup, Markdown, HTML of a closed set).
- Fields of a closed set first: notes, Markdown files, a product's descriptions, a form's rich text field, an e-mail. There the editor's output and the server filter's list (`pg_sanitize_rich_text()`) can be one list, and a visitor no longer loads CKEditor.
- Free HTML last, or never: a page region that holds markup of any kind is what took CKEditor its years (tables, nested lists, paste from Word, each browser's own behaviour). It stays with CKEditor 4, and that surface shrinks as classic pages move to the designer.
- Why not a ready one (the architect's recollection, not checked on 2026-11-30): editors that keep a model write the HTML again, the CKEditor 5 ground; the large ones that edit in place are GPL or paid; small ones under MIT exist, each a third editor with its own look, dialogs and bridges, kept by a few people.

## What makes it costly? (to plan for, not a ground against it)
- The tests: an editor's faults show only in a browser. Its plan starts with a browser test set for the core (typing, selection, undo, paste, IME, a phone's keyboard) before a new profile.
- Paste from Word and Google Docs: the plan names it as built or as left to CKEditor, never unsaid.
- Screen readers and right-to-left text: each profile's tools named as the box's are.

## What comes first?
- Its plan is written by the architect after the launch, from a census of every place a rich text editor is drawn: who writes there and which markup the field must keep.

Related: docs/memory/ui/rich-text-editor-library.md, docs/memory/workspace/workspace-editor-toolbar.md, docs/memory/workspace/mail-html-written.md
