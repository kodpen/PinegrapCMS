---
name: bug-hunt-areas-record-write-on-page
description: Bug hunt of writing a record on its page (the Content tab, New post, Fields not on this page, 2026-12-05): what was fixed, what read clean, what was left
module: record_edit, record_content, record_new
---

## Which area and files?
- Steps RW1 to RW3 of `plans/record-write-on-page.md`: `includes/fn/record_content.php`, `includes/fn/record_new.php`, `includes/fn/record_edit.php`, the designer sub actions `content_records`, `record_new_*`, and the parts `newrecord` and `recordedit`.
