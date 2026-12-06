---
name: bug-hunt-areas-comment-list-edit
description: Bug hunt of the Comments list and its quick edit (2026-12-06, PR #14139): two faults fixed (sort values after a save, stars on product questions), what read clean, what was left
module: comment_list_edit
---

## Which area was hunted?
- `view_comments.php` (filters, unanswered count, rights), `includes/fn/comment_list_edit.php` (fields, form values, cells, answer, write), `includes/forms/comment_form.php` (checks, publish columns, save, after save), read against `edit_comment.php`, `pg_list_edit_request()`/`pg_list_edit_parse()` and `assets/js/pg_list_table_edit.js` (answer painting, undo, apply).
- Not read again: the product question rules (`bug-hunt-areas-product-questions.md`), the comment mails and the scheduled publish (`bug-hunt-areas-comments-reviews.md`).

## What did it fix?
- A quick edit answer drew the cells without their `data-pg-sort-value`: after a change the browser sorted the row by Published, Featured, At a Scheduled Time, Cancel if Added First and Rating as they were drawn. `pg_comment_quick_saved()` now carries `sort` for each cell that has one (`tests/comment_list_edit_test.php`).
- A product question and its answer carry no stars, yet the list offered a Rating cell and the comment screen drew the stars on them on a product page that rates reviews. `pg_comment_form_rates()` (comment_form.php) decides for both: page rates comments and kind is not question or answer.

## What was read clean?
- Rights: the quick edit gate (role below User or `no_acl_check()`), then `check_edit_access()` on the comment's folder; a comment whose page is gone is refused to a User; a view-only folder is neither listed nor written.
- A comment deleted meanwhile: refused with "Record not found."; deleted after the save, the answer keeps the typed value.
- Publish and unpublish: the stored choice plus the one change, the shared validate and publish columns, the mails only for a comment just published, the product rating recount.
- The schedule round trip: shown and read in the site's format with no time zone shift; at most 19 characters fits the 12-hour form.
- The unanswered count and the list read the same folders (edit rights, inherited).

## What was left?
- Undo of a Published or schedule change writes the old cell value back, which cannot restore the other half of the publish choice (a schedule undone after Published Yes ends unpublished, not scheduled; a schedule set on a published comment and undone ends unpublished). The generic undo carries one cell; a fix is a design question for the list driver.
- The answer does not add or remove a cell's field: Cancel if Added First becomes editable only after a reload once a comment is scheduled from the list, and a refused change says "This column cannot be changed here." once it is published. The driver (`pg_list_table_edit.js`) paints values, not fields.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/list-table-quick-edit-comments.md
