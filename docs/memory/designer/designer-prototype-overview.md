---
name: designer-prototype-overview
description: Start file of the designer-prototype-* cluster: the prototype viewer (prototype.php), its share links and the comments on them; which file holds which part
module: prototype_links
---

## What is it?
- `prototype.php` plays a design's saved drafts as a clickable prototype: for roles 0-2 from the Visual Page Editor's Play, or for anyone holding a share link. The page is drawn in a session-less frame signed for one browser; its links are rewritten to lead back through the viewer.
- A share link (`prototype_links`) is made from the page tab menu's "Share prototype" dialog or the API: for the team or for anyone, with an expiry, an optional password, comments and approval.
- A link with "Allow comments" lets its guests pin comments on the page; the designer reads and answers them in the Prototype comments list.

## Which decisions bind it?
- Owner, 2026-11-16 (`workflow/decisions-made-product-59.md`): what customers see of each other's comments and how long they are kept.
- Owner, 2026-11-20 (`decisions-made-schema-29.md`, `decisions-made-product-93.md`): a link may share a release bundle's preview; a customer approves each page, sealed to the draft seen (`prototype-approval.md`).
- Poll 271 (`decisions-made-schema-57.md`): the pages opened on a link kept in `prototype_links.pages_opened`.

## Which file holds what?
- The viewer and its frame: `designer-prototype-viewer.md`; how a draft's links are rewritten: `designer-prototype-viewer-links.md`.
- Share links (makers, audiences, password, token out of the logs, uses): `designer-prototype-share-links.md`; the link's frame: `designer-prototype-share-link-frame.md`; pages opened ("12 of 37 pages opened", "Show pages"): `designer-prototype-share-link-pages.md`.
- Comments: what a row keeps and the guest's door `designer-prototype-comments-door.md`; the viewer's comment mode `designer-prototype-comments-viewer.md`; the designer's list `designer-prototype-comments-list.md`; "Make a task" `designer-prototype-comments-task.md`; rules a change keeps `designer-prototype-comments-rules.md`.

## How is a new part added?
- A column on `prototype_links` is a step of the open version behind `install_table_exists()`, read behind `pg_schema_has()`; pure helpers in `includes/fn/prototype_links.php` with a test in `tests/prototype_links_test.php`; the dialog in `_pgPrototypeShareDialog()` (`assets/js/style_designer.src.js`).

Related: docs/memory/designer/prototype-overview.md
