---
name: sketch-form-band
description: A sketch's Form band is a Custom Form widget the page's Save makes a working form; the contact block only when the widget cannot be made, said on the lines (#17168)
---

## What does a Form band build?
- A Custom Form system widget (`custom_form`, `form_source` page), not the palette block `contact-form`. Before #17168 the block was a plain HTML form with no action: the "Describe it" contact page saved and sent nothing, and Publish said "This form has no action".
- Fields: Name, Email (tied to the contact's email), Subject, Message (text area), then the CAPTCHA and Send, built by `_sdSketchFormTree()` through `_cfBuildFromFields()` in `style_designer.src.js`.
- The page's Save makes the form (`pg_cf_reconcile_page_form()`): its name is the page title, like any new page form. Nothing is written before Save.
- The page is told at the site's own address (`_sdSketchSeedForm()`, as `_cfSeedNotifyAddress()` for a palette form), so the administrator gets each message. A page that already has a form or an address keeps it.
- Each built page gets its own widget and form; "Build again" of a kept, edited form leaves it.

## What if the widget cannot be made?
- The builder gives the form part `widget: 'form'` and a `spare`: the contact block built as any block (`pg_sketch_builder.js`). When the host's widget request fails (no right, a failed request), the part's `widgetOr()` places the spare and marks it `loose` (`style_designer_sketchbuild.js`); its block styles join only then (`usedBlocks()`).
- "Build the page" then says, on an amber line: "Its form saves and sends nothing yet: put a Custom Form widget in its place."
- The "Describe it" run collects those pages (`auto()` answers `{ok, uid, loose}`) and its last line adds "The form on {pages} saves and sends nothing yet: put a Custom Form widget in its place."

## Tests and what was not checked?
- `tests/sketch_builder_test.php` (form part and spare), `tests/sketch_build_test.php` (fallback, block styles, core wiring), `tests/site_run_test.php` (the last line).
- Not run on a sandbox: the widget row's creation and the Save that makes the form are the existing paths of a palette Custom Form.

Related: docs/memory/designer/sketch-build.md, docs/memory/designer/site-run.md, docs/memory/designer/custom-form-settings-shortcut.md
