---
name: duplicate-page-hunt
description: Bug hunt of Duplicate Page (duplicate_page_f.php, 2026-12-18): binned page refused, item comment switches and record comment counters copied; what read clean
---

## What was the area?
- The Duplicate Page action (`duplicate_page.php`, reached from the page toolbar's Duplicate Page) and `duplicate_page()` in `duplicate_page_f.php`, with everything it copies. Its Find & Replace part belongs to Duplicate Folder ([[duplicate-folder-hunt]]).

## What did it fix?
- A page in the Recycle Bin could be duplicated by its address (`duplicate_page.php?id=`): the copy landed in the bin's folder with no bin record and an ordinary name. `pg_duplicate_page_binned()` makes `duplicate_page()` refuse it with "{name} is in the Recycle Bin. Restore it first.", as the File Manager's paste does.
- The copy lost each item's own Allow new comments switch (`allow_new_comments_for_items`): a product or record whose comments were closed on the original took new comments on the copy. The rows are copied to the new page.
- Copied comments about a form record had no `submitted_form_info` row on the copy, so a form list view linked to the copy showed those records with no comments and no newest comment. `pg_duplicate_page_comment_records()` lists the records and `pg_comment_refresh_record_info()` rebuilds each; views start at 0.

## What read clean?
- Access: `validate_user()`, the user area gate, CSRF token (`validate_token_field()`, the toolbar link carries it), role 3 needs Create pages, edit rights on the page's folder; page types a role-3 user may not set become standard (the list matches `pg_page_type_user_may_set()`).
- Not kept, rightly: `page_home`, `publish_at` / `unpublish_at`, the `seo_*` scores, revisions (`pg_page_revisions_forget()`), watchers, short links, experiments, page bundles, rendered translations (`page_translations` is a render cache keyed by text, the copy renders anew), verified purchases on reviews.
- Kept: the design's files limited to the page (`pg_page_copy_design_files()`).
- Kept: regions (own rows), tree and generated code, meta tags, JSON-LD, canonical and robots, AI marks, draft record, designed and classic form fields with their own ids, form list/item view and directory settings, calendars, search results settings, preview styles, the custom layout file with remapped field ids, comments with replies, stars, store answers and questions. Comment attachments share one file row on purpose: every delete path checks other users first.
- Escaping: the error goes through `h()`; the notice is a fixed `lang()` string.

## What was left?
- `page_custom_css` / `page_custom_js` / `page_custom_fonts` are not copied: legacy columns whose values moved to the design (`edit_system_style.php` reads them only as a fallback). Not a fault today.

Related: docs/memory/ui/duplicate-folder-hunt.md, docs/memory/data/comment-page-copy-columns.md
