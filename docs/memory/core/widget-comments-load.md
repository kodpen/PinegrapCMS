---
name: widget-comments-load
description: How the comments widgets' two files are loaded since functions.php no longer names them: who calls pg_widget_load('comments'), what every drawn page asks without them, what it saved
module: widgets_comments, widgets_comments_recent, widget_helpers
---

## Who loads the comments widgets' files?
- `pg_widget_load('comments')` (`includes/fn/widget_load.php`) brings `widgets_comments.php` and `widgets_comments_recent.php`. What draws, saves or answers a comments widget calls it before the first line that names one of their functions.

## What does every drawn page ask without them?
- Which pages a comments widget is on and whether the page is drawn for the editor's preview: both answers and the record they keep stand in `widget_helpers.php`, once. A second record would draw the classic comments block beside the widget.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
