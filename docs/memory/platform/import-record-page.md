---
name: import-record-page
description: Which page of a form gets an imported post's comments and its old address, made in the Page Design Studio or classic, the order among several, and the same for a product
module: importers
---

## Which page is a form's record page to an import?
- A page made in the Page Design Studio with a record view widget (`form_item_view`) of the form, or a classic Form Item View page. `pg_import_item_page()` (`includes/import/item_page.php`) picks one; the comment writer, the redirect writer and the check before the import all ask that file.
- Its list is `pg_reference_views()`, so a page in the Recycle Bin, among the drafts or in an archived folder does not count.
- Before (#22140) only the classic type was asked: on a site made in the Studio every comment was skipped and no post's old address led anywhere.

## Which one, when a form has several?
- For the comments, one with comments switched on comes first.
- Then: one that shows this record (its filters let it in), one everybody may open (folder, access setting, no filter on the reader), a designed one before a classic one as the API's record address does, the lowest page id.
- None is left out for the order's sake: a post kept off every page today still gets its comments and its redirect on the first of them.
- Comments are drawn for a page's first record view: a page whose first view is another form's takes none.

## Under which page does the record's name stand?
- A designed page answers for its records' names itself (`/article/<name>`). A classic Form Item View page does not: the name stands under the first public classic list that opens it (`/blog/<name>`), as in the API's record address; with no such list the redirect takes `?r=<code>` (`pg_import_item_named_page()`).
- Before #24209 every old article address of a classic site led to `/blog-post/<name>`, a 404.

## And a product's old address?
- `pg_import_product_page()`: a designed page with the Catalog Detail widget, else a `catalog detail` page; one a visitor may open first, no draft, bin or archive.

## What does the check say?
- "The form has no page that shows its records" for the comments of new posts only when no form of the site has such a page (`pg_import_item_page_any()`); the form is chosen after the check (`import-check-comments-records.md`).

Tests: `tests/import_item_page_test.php`, `tests/import_check_test.php`.

Related: docs/memory/platform/import-redirects.md, docs/memory/designer/comment-record-threads.md
