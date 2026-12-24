---
name: designer-new-page-frame
description: What a new page of a design starts with - the shared components more than half of the design's pages carry, before and after an empty main; the "Add Page" window's choice; the API's parameter
module: design_frame
---

## What does a new page of a design start with?
- With "With this design's header and footer" chosen in the "Add Page" window (the choice it opens with), the page starts with the design's frame: every shared component that more than half of the design's pages carry, and an empty `main` between them. "Blank page" starts with nothing, as every new page did before.
- No page a site already holds changes. The symptom it fixed: a first "About us" page of a shop ended with a generic menu, because the shop's own header stood only under "Shared" > "In this design" (#19272).

## Which components count, and where do they stand?
- A collection's own page that places none of the components does not count (`_pg_design_frame_bare()`, in the editor `_sdFrameBare()`, #19772): counted, the first collection of a design with one page took the header from every page made after it.
- Counted over all of the design's other pages outside the Recycle Bin, e-mail pages and drafts too: 31 of 38 counts, 19 of 38 does not. A design with one page counts that page's components.
- Only a component placed at the top level of a page counts; one inside a section is that page's content. A system widget (the newsletter band) is not a shared component here, and one that no longer exists is left out.
- Before or after the main content is where most of those pages carry it, in their order. A page's main content is its `main` element; without one, its first top-level part that is not a shared component.
- A component comes as most of those pages place it: the same variant and the same fields of its own.

## Where is it built?
- `includes/fn/design_frame.php`: `pg_design_frame($style_id)` counts (`pg_design_frame_of()` is the pure part), `pg_design_frame_tree()` makes the tree, null when no component counts.
- The "Add Page" window (`pg_designer_target_modal()`; Pages and the File Manager open the same one) asks `designer.php?action=design_targets` with `frame_style_id` for the names when a design is chosen. With no names it shows no choice and the page starts blank; "New design" never has one.
- The editor's address then carries `frame=1`; `pg_designer_start_action()` hands the tree over and `_pgStartAction()` opens the new page with it.
- The API's `design.pages.create` takes `frame` (default false: blank as before; refused together with `copy_from`; a dry run lists the components). The agent guide tells an assistant to send it unless the person wants a blank page.
- In the editor, "New Page" of the page strip's "+" and "Add Page" of the Pages window start with the frame without asking (`_sdDesignFrame()`), counted from the pages as they stand there, unsaved ones too; a new page nothing was put on yet does not count. `_sdFrameOf()` is the JavaScript twin of `pg_design_frame_of()`: change both, `tests/design_frame_test.php` compares them.
- The other doors that make a page: `designer-page-doors-frame.md`.

## How do the empty page's starts work with a frame?
- A page of shared components around an empty `main` counts as empty. The question and the three cards show, and "Add a section" and "From a document" fill the `main`. A page built from "Sketch it" takes the frame of the page it was started from, so a drawn header is not built a second time.
- The cards' layer is 22: the link marks (20) and spacing handles (21) of the frame would draw over them.

## What does the Blocks list show?
- "Page Header" and "Page Footer" list the design's own shared components first, the generic blocks after; which list a component goes to follows where the design's pages carry it.
