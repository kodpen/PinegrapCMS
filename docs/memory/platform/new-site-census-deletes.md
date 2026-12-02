---
name: new-site-census-deletes
description: Census ND1, fixed by ND2 (#12621): pages with submitted forms, their folder and page styles that cannot be deleted; the Empty Recycle Bin and Edit Page Style refusals now
---

## Why can a page with submitted forms not be deleted?
- The starter's blog is a classic custom form page (blog-form) whose posts are its submitted forms (8). Others: staff-directory-form 13, video-gallery-form 6, new-services-project 2, three with 1.
- The submissions (`forms` rows) reference the page row, so every delete refuses a page that has any: the Recycle Bin's permanent delete (`pg_delete_page_record()`, `includes/explorer/recycle_bin.php`), the folder delete check, Edit Page and the pages list's fallback deletes without the bin.
- The rule tests the `forms` rows, not the page type: a designed page whose Form widget holds submissions is type `standard` and was deleted from the bin with its rows left behind until ND2 (#12621).
- The way out: the Forms screen lists a binned form as "BLOG [IN RECYCLE BIN] (8)"; deleting its submissions there (`pg_submitted_form_delete()`, comments too) lets the bin empty.

## What does Empty Recycle Bin say when it refuses?
- One line per page in the person's own name, not the bin's parked `pgbin_<id>_` name: "blog-form holds 8 submitted form(s) and cannot be deleted." (`pg_recycle_submissions_refusal()`), then once "Delete their submitted forms on the Forms screen first." (`pg_explorer_hard_delete_message()`).
- The answer carries `forms_page_ids`; the explorer's toast (`binDeleteToast()`, `view_folders.php`) has an "Open Forms" button to `view_submitted_forms.php?custom_form=<id>` for one page, `[All]` for several.
- Before #12621 the refusal named the parked name and said nothing of the Forms screen.

## What happens to a folder holding such a page?
- Measured: the staff pages folder (18 pages, three forms with submissions) binned, then "Empty Recycle Bin": 15 pages deleted, the three refused, the folder kept in the bin with them.
- The answer is `partial` with `deleted` counting what went out of the folder (`pg_delete_folder_recursive()`'s `$removed`): "15 item(s) were permanently deleted." then the refusals, as a warning toast that stays until closed.
- Before #12621 it read `deleted: 0` with only the refusals: the person was told nothing went while most of it had.

## Why can a classic page style not be deleted?
- Edit Page Style (`edit_custom_style.php`) refuses while a folder or page holds the style; the starter's root folder uses `interior`, so that one stays until the root folder's style changes (by design).
- What holds it is read once, by `pg_style_holders()` (`includes/fn/style_usage.php`), for the Delete button, its post and the Summary's Folders and Pages: every folder using it, pages by `pg_style_pages_holding_where()`, so a binned page built on the style holds it on neither side.
- The refusal names up to five holders, then "and N more" (`pg_style_holders_message()`), in the button's message and in the post's error.
- Before #12621 the screen counted binned pages with a plain `page_style` query and drew a disabled Delete the post would have accepted; the message named nothing among 181 pages.

## What is not a deletion fault?
- What a template leaves of the starter site and a second template of the first (`new-site-census-leftovers.md`): at installation the leftovers are taken (`install-starter-leftovers.md`); a second template of the first is left as it is.

Related: docs/memory/platform/new-site-census-starts.md, docs/memory/platform/new-site-census-leftovers.md, docs/memory/platform/design-template-install-at-setup.md
