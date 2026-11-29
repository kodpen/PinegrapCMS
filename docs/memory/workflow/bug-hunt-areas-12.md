---
name: bug-hunt-areas-12
description: Bug-hunt areas of 2026-11-29 (k1, request 3716) for the free places and the round of 30: fourteen code areas of the designer, the Artifact Canvas, office files and the Workspace
---

## Why a new list?
- k1 (request 3716, agent channel message 15902): every area of `bug-hunt-areas-10.md` and `-11.md` was given out or waited on an open PR or a plan step, two of its ten places stood free, and the round of 30 needs about 25 more. Checked: no plan step could be given out; the three open `bug` issues had their PRs.
- The owner's order and how it is read: `bug-hunt-areas-10.md`. These areas and those of `bug-hunt-areas-13.md` serve the hunts beside the work and the round.

## How were they chosen?
- Code that gained the most lines since 2026-11-24, or that takes a file or text from outside, whose files no `workflow/bug-hunt*.md` named on 2026-11-29.
- An area whose code draws a screen opens it on a sandbox as `bug-hunt-areas-11.md` says, against the drawing named with it.

## Which areas? (scripts in `assets/js/`, modules in `includes/fn/`, Workspace files in `includes/workspace/`)
- `office-pptx-design`: a .pptx read as a design and opened on the Artifact Canvas: `office_pptx_design.php`, `office_pptx_canvas.php`, `office_pptx_slides.php`, `image_editor_design.php`, `pg_image_editor_design.js`.
- `sheet-formulas`, once the `sheet-editor` hunt has ended: `office_formula.php`, its twin `pg_office_formula.js`, `office_size.php`.
- `canvas-starts-frames`: "Start from a design", photo frames, text styles, Elements, resize: `pg_image_editor_starts.js`, `_frames.js`, `_textstyles.js`, `_elements.js`, `_resize.js`.
- `markdown-component` (DO26): `markdown.php`, its twin `pg_markdown.js`: the HTML a page shows from what an operator typed (`designer/markdown-component.md`).
- `collection-pages`: "New collection with pages": `collection_pages.php`, `collection_rows.php`, `widgets_lists_tree.php` (`designer/collection-pages.md`).
- `layout-convert` (the LE10 steps): `layout_convert.php`, a classic form layout turned into its widget's elements.
- `designer-sketch`: `style_designer_sketchai.js`, `_sketchbuild.js`, `_sketchdetails.js`, `_sketchread.js`, `pg_sketch_reader.js`, `pg_sketch_details.js`, `sketch_ai.php`; the run of "Describe it": `site_plan.php`, `style_designer_siterun.js`. Drawing: `designer/designer-sketch-drawing.md`.
- `designer-shapes-backgrounds`: `style_designer_shape.js`, `_curve.js`, `_bglayers.js`, `pg_clip_shape.js`, `pg_bg_layers.js`, `pg_size_style.js`.
- `page-transitions`: `style_designer_pagetrans.js`, `pg_page_scroll.js`, what a page prints for it (`designer/designer-options-page-transition.md`).
- `publish-new-version`: a live page's new version and the Publish check's Content group: `page_versions.php`, `pg_designer_publish.js`, `pg_publish_content.js`, `pg_publish_findings.js`, `style_designer_versions.js`.
- `task-read`: a task opened as a page in the drawer, New task's short form: `workspace_task_read.js`, `workspace_my_tasks_board.js`.
- `notes-import`: a zip from another note app: `notes_import.php`, `notes_enex.php`, `notes_keep.php`, `notes_notion.php`, `notes_onenote.php`, `notes_html.php` (`workspace/workspace-notes-import.md`).
- `notes-lock`: `note_lock.php`: the PIN, the wrong tries, what a locked note shows in search, a channel and the API.
- `wtable-import`: `wtable_import.php`, the import routes of `api_wtables.php`.

## What is left alone?
- As in `bug-hunt-areas-10.md`: `style_designer.src.js`, the Prototype view's files while its steps run, the files of an open PR. A fault there is a `bug` issue.
- Each hunt writes its own `bug-hunt-areas-<area>.md`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-10.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workflow/bug-hunt-areas-13.md
