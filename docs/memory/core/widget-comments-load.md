---
name: widget-comments-load
description: How the comments widgets' two files are loaded since functions.php no longer names them: who calls pg_widget_load('comments'), what every drawn page asks without them, what it saved
module: widgets_comments, widgets_comments_recent, widget_helpers
---

## Who loads the comments widgets' files?
- `pg_widget_load('comments')` (`includes/fn/widget_load.php`) brings `widgets_comments.php` and `widgets_comments_recent.php`. What draws, saves or answers a comments widget calls it before the first line that names one of their functions.
- Outside a drawn widget: `add_comment.php`, `get_page_content.php` (the classic comments block of a page with comments on, and an e-mail page with markup of its own), `fn/comments.php`, `comment_likes.php`, `comment_own.php`, `comment_mail_subject.php`, `mail.php` (the two comment e-mails), `product_questions.php`, `designer.php`, `legacy_to_designer_plan.php`, `widgets_catalog.php`, `widgets_parts.php`, `widgets_region_starters.php`.

## What does every drawn page ask without them?
- Which pages a comments widget is on and whether the page is drawn for the editor's preview: `pg_comments_widget_pages()` and `pg_comments_preview_page()` and the record each keeps stand in `widget_helpers.php`, once. A second record would draw the classic comments block beside the widget.
- `pg_comments_mask_email()` is there too: `api/resources/form_reply.php` asks nothing else of the family.

## What did it save?
Measured 2026-12-26 (#21707), peak MB without OPcache. The bare loads at CI's path, before → after:

| Load | 7.1 | 8.6 |
|---|---|---|
| visitor's page | 80.6 → 79.4 | 78.1 → 77.0 |
| panel screen | 85.6 → 84.4 | 82.7 → 81.6 |
| general job, nothing due | 86.3 → 85.1 | 83.4 → 82.3 |
| Site API call | 143.8 → 142.5 | 135.9 → 134.8 |

- A whole visitor's request on a sandbox: a page without comments 83.7 → 82.5 (7.1) and 81.5 → 80.3 (8.6). A page with a comments widget or the classic block costs what it did before (84.5 and 82.1).

## How is it proved?
- `tests/widget_load_test.php` draws the thread and the recent list, and the classic block beside a drawn widget and without one, in a request that loads what `functions.php` does.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
