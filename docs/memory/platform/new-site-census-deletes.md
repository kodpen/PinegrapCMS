---
name: new-site-census-deletes
description: Census ND1 (sandbox): what the classic sample site cannot delete (blog form with posts, its folder, a page style), each cause, and the faults ND2 fixes
---

## Why can a blog with posts not be deleted?
- The starter's blog is a classic custom form page (blog-form) whose posts are its submitted forms (8). Other forms with stored submissions: staff-directory-form 13, video-gallery-form 6, new-services-project 2, three with 1.
- The page goes to the Recycle Bin, but emptying the bin refuses it: "These pages contain submitted forms and cannot be deleted" (`pg_delete_page_record()`, `includes/explorer/recycle_bin.php`; same rule in Edit Page and the pages list). The submissions reference the page row.
- The way out exists: the Forms screen lists the binned form as "BLOG [IN RECYCLE BIN] (8)"; deleting its submissions there (`pg_submitted_form_delete()`, which takes their comments too) lets the bin empty. Measured: the 29 submissions of the four binned forms deleted with that writer, then the bin emptied with no refusal.
- What makes it feel impossible is the refusal: it names the bin's parked name (`pgbin_<id>_blog-form`), not the page's name, and says nothing of the Forms screen.

## What happens to a folder holding such a page?
- Measured: the staff pages folder (18 pages, three forms with submissions) binned, then "Empty Recycle Bin". 15 pages were deleted, the three refused, the folder stayed in the bin, and the answer read `deleted: 0` with only the refusals (`pg_explorer_handle_hard_delete()`). The person is told nothing was deleted while most of it was.

## Why can a classic page style not be deleted?
- Edit Page Style (`edit_custom_style.php`) refuses while any folder or page uses the style; the starter site's root folder uses `interior`, so that one stays until the root folder's style is changed (by design).
- Measured fault: with the two pages of `interior-blog` in the bin, the screen still drew the disabled Delete ("You may not delete this page style because it is being used by at least one folder or page."); a posted delete was accepted and binned the style. The screen counts pages with a plain `page_style` query, binned pages included; the post uses `pg_style_pages_holding_where()`, which leaves them out.
- The message names no page or folder, so the person cannot find what holds the style among 181 pages.

## What was read in code but not run?
- A designed page whose Form widget holds submissions is page type `standard`; the bin's refusal tests only `custom form`, so emptying the bin would delete the page and leave its submissions (`forms` rows) with no page. hello-pinegrap's blog post form holds 4. Not run on the sandbox: ND2 proves it with a red test first.

## Which faults does ND2 fix? (each in its own screen's code, tests red first)
- The bin's refusal names the page, not its parked name, and points to the Forms screen filtered to that form.
- Emptying the bin reports what it deleted when part of a folder is refused.
- Edit Page Style's Delete button uses the same holding rule as the post, and the refusal names what holds the style.
- The designed-form page with submissions is refused by the bin like a classic one (if the red test confirms it).

## What is not a deletion fault?
- What a template leaves of the starter site and a second template of the first (`new-site-census-leftovers.md`): what to do with those is the architect's, with the plan's three answers.

Related: docs/memory/platform/new-site-census-starts.md, docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/design-template-install-at-setup.md
