---
name: record-write-on-page
description: Plan (owner 2026-12-04): a blog post or collection record is added from the designer's Pages window and written on its own record page, with its other fields and warnings beside it
---

## What is asked?
- Owner (2026-12-04, `workflow/decisions-made-product-159.md`): posts are added and written in the designer, on the page that shows them, in a place apart from the pages; the writer sees the page's warnings and how the post will look.
- It widens record edit in place (`designer/record-edit-in-place-overview.md`), which corrects a record's printed texts and pictures.

## What binds every step?
- The drawing decides: `designer/record-write-on-page-drawing.md`, boards W1 to W3, every numbered line.
- Everything record edit in place binds stays: design and content apart, a save only through the item's own writer with its history, never over a field changed meanwhile, only for who may edit the record on its own screen, and "Open the record" where content waits for approval.
- A record stays a `forms` row; Add and Edit Submitted Form keep working and show the same record. No table or column; a step that needs one stops and asks.
- For every collection with a record page. A product or an event is not a record here.
- Every new sentence through `_sdT()` with its Turkish (`tools/tr_add.php`); the JavaScript in the designer's parts, never in a built bundle.
- Each step opens its screen at 1440 and 390 px and fills the PR's "Screen check".

## Which steps?
- `record-write-on-page-steps.md`: RW1 to RW6, one PR each. The holder, the architect, marks lines `free`.
- Order: RW1 first; RW2, RW3 and RW4 after it, one at a time where they share `style_designer_recordedit.js`; RW5 after RP5 of `record-pages-measured`; RW6 last.

## What is left out?
- Approval of record changes (`designer/content-proposals-overview.md`): as today, such a person gets "Open the record".
- A record's translation, its history and its rows editor: on the record's own screen.
- Writing a record on the live site without the designer.

## How does it close?
- The last step's PR moves what lasts into `designer/record-edit-in-place-overview.md` and its files, keeps the drawing file, and deletes the plan files.

Related: docs/memory/plans/record-write-on-page-steps.md, docs/memory/designer/record-write-on-page-drawing.md, docs/memory/workflow/decisions-made-product-159.md
