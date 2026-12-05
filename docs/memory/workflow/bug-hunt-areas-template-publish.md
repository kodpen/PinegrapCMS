---
name: bug-hunt-areas-template-publish
description: Bug hunt of design template Publish (2026-12-05, #13475): set-ups, a site with pages, palettes, a deleted design; four fixes, one issue, what read clean
---

## Which area was it?
- "Design template Publish": the set-ups of TF1 (features) and TF2 (bookings), Publish onto a site that has pages (TF4), palettes and looks (TF3, TF5), what a deleted design leaves (TF7). The Publish code and its helpers only, not the templates' own files. PR #13475.

## What was fixed?
- "Make this the site's design" moved to the Recycle Bin a page of the same name whose template tab the operator had closed: nothing replaced it. Only a clash whose tab is open counts now, in the ask too (`pg_design_template_clashes_for_tabs()`, the sheet posts the tabs with the preview).
- A page it could not move (no folder access, an experiment's variant) stayed with no word in the result; it is listed now with the reason, as a warning (`pg_design_template_replace_items()`).
- After it, the sheet's "On the site now" listed the pages as "anasayfa-2" though they were saved as "anasayfa": the result read the rows from before the renaming (`assets/js/pg_designer_publish.js`, seen on the sandbox).
- A deleted design left behind a template folder that held only its drafts: a draft counts in the folder `page_drafts` sends it back to, and another design's draft keeps that folder (`pg_design_leftover_page_folders()`).

## What became an issue?
- #13488: on a site with the shop off, Market, Courses, Charity and Salon open without their shop pages (`requires`), yet Publish switches the shop on. Needs a decision; `includes/fn/designer.php` was held by an open PR.

## What was read and found clean?
- The set-ups run twice (each does only what is missing), the role gate (0 to 2) on preview, run and replace, the features' savers and module loading, the booking set-up's due check, staff hours and Site Log line, the install path's run.
- The replace plan (names, home tab, links, two tabs of one name), the server and editor relink, a failed save after the set-up (the set-up does not run again), Publish waiting for the choice.
- `pg_design_palette_css()` with and without paper and accent, the template's palettes and looks worn at Publish.
- The deleted design's components (another design's or page's stay), its restore under new ids, the Recycle Bin record.

## What is left?
- With "Make this the site's design", a page whose template tab is left a draft still replaces the live page; the decision (`workflow/decisions-made-product-157.md`) names every page of the same name.
- The booking result's "N days a week" counts the template's hours even when the publisher kept hours of their own.
