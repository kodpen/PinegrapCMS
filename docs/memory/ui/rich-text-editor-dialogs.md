---
name: rich-text-editor-dialogs
description: The look of the rich text editor's (CKEditor 4) dialogs: phone width (rules in backend.src.css and livesite.src.css), white with light form controls in dark mode
module: editor
---

## Why do the dialogs fit a phone?
- CKEditor gives each dialog a fixed width (IFrame, Image, Media Embed 440 to 535 px). Below 576 px a rule in `backend.src.css` (panel) and `livesite.src.css` (sites) makes a dialog the screen width less 16 px, stacks its rows and wraps its title; the container scrolls a tall one. Its first selector is `.cke_dialog_container .cke_dialog` to outrank the skin's `.cke_reset_all *` (#12600).
- A dialog is a table a wide part widens: Special Character cells lose side padding, an html part scrolls, tabs lose the 90 px minimum, the contents table is full width, the Alt+0 help loses its 600 px.
- The dialogs are white in dark mode too; `color-scheme: light` on `.cke_dialog` keeps their checkboxes and lists light (they were dark boxes).
- `livesite.min.css` is kept by hand and holds only the field rules and `color-scheme`, not the phone block.

Related: docs/memory/ui/rich-text-editor-build.md, docs/memory/ui/site-editor-dialog-fields.md
