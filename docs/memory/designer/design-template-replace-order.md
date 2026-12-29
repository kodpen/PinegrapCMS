---
name: design-template-replace-order
description: "Make this the site's design": shared components, set-up, then the save that moves the earlier pages; a stop moves nothing; where the moved pages and the set-up are told
module: design_template_replace
---

## In which order does Publish go?
- The changed shared components (`bridge.before()`, `_pgPublishBefore()`), the set-up, the save. The question about a component somebody else changed comes with the first: "Cancel" has switched nothing on and moved nothing, and the choice of the sheet stands for the next press.
- The components are pushed as the window holds them, with the numbered names; the server relinks the rows afterwards, so its own relink is never read as somebody else's change.
- Until #23235 the set-up's request did it: a shared component only clicked before Publish stopped the save with "A shared component was changed meanwhile" when the earlier pages were already gone, and Cancel left the site without its home page.

## Does the site answer meanwhile?
- Yes: the move, the relink of the rows and the writing of the pages are one transaction (`START TRANSACTION` … `COMMIT` in `pg_designer_screen_post()`). Without it the home page answered 404 for about a tenth of a second (38 pages, polled every 60 ms). No schema change or other commit may be put in that stretch. A `page` table still MyISAM has the short gap.

## Where is it said what was moved?
- A first save goes on to the new design's address, where the sheet is gone: the save's notes say which pages went to the Recycle Bin (the first five by name; the Site Log has all), a warning names each page that stayed and the name its new page got, and the set-up's lines go along (`bridge.said()`). Before #23239 none of it was seen.

Related: docs/memory/designer/design-template-replace.md, docs/memory/designer/design-base-version.md, docs/memory/designer/designer-publish-sheet.md
