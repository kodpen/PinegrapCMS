---
name: designer-page-doors-frame
description: Every door that makes a page in a visual design and whether the page starts with the design's own header and footer: Add Page, Pinegrap AI, the Workspace assistant's form, imports, the API, copies
module: design_frame
---

## Which rule decides the header and footer?
- One rule for every door: the design's frame, the shared components more than half of its pages carry (`designer-new-page-frame.md`). A design with no such component gives a page without them, and no page a site already holds changes.
- The frame places references: no shared component is copied, and a door that is handed a page already carrying one of the frame's components does not place it a second time.

## Which doors start the page with the frame?
- "Add Page" (Pages, File Manager), the Forms screen's "New form", the editor's "+" and Pages window: unless "Blank page" is chosen where it is offered.
- The Workspace assistant's new form (`ws_change_write_form_new()`) and a page an import writes (`pg_import_write_page()`): `pg_design_frame_around()` puts the frame round the page's content. An export file holds a page's body only, never the old site's header.
- `design.pages.create` of the API: when `frame` is sent.

## Which doors bring their own header and footer?
- A copy (Duplicate, a copy to another design, `copy_from`, the Workspace assistant's new page made of its template page): the source page's own parts.
- "Describe it" makes one header and footer for the run and frames its pages and the site kit in them.
- A page read from an HTML or ZIP file into the editor keeps what the file holds.
- A classic page (`add_page.php`, a calendar page made there) has a page style, not a design.
