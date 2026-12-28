---
name: record-likes
description: A signed-in member's like of a record on the server (2026.11.0, plan record-likes RL1): the record_likes table, who may like, the record_like.php door, the widget's switch, deletes, export, erasure
---

## Where is it stored?
- Table `record_likes` (form_id = `forms.id`, user_id, created_timestamp; primary key record + member, `idx_user`): `upgrade_2026_11_0_record_likes()`.
- The like belongs to the record, not to a page: two pages that show it give one number.
- The number is counted from the rows; no column keeps it (`workflow/decisions-made-schema-136.md`).

Related: docs/memory/designer/comment-likes.md, docs/memory/designer/record-list-order-by-stars.md
