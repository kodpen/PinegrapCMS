---
name: decisions-made-schema-137
description: Decisions made, schema part 137 (2026-12-28): a member's like on a record, the table record_likes (form_id, user_id), counted and not kept
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-136.md`.

## How is a member's like on a record stored? (owner, 2026-12-28, agent channel polls 614 and 615, messages 11502 and 11524, #19378)
- Before: a record could be rated with stars (`comments.rating`) and not liked. #6296 (2026-11-03) had put record likes in a plan after 2026.11.0, its table to be asked there.
- Poll 614 named "bir tablo" for a member's like, its count and a list ordered by it; he chose "Önerdiğin gibi başlasın". Poll 615 asked whether that changes #6296; he chose "Evet, beğeni şimdi; takip sonra".
- Decided: one new table `record_likes`: `form_id INT UNSIGNED NOT NULL`, `user_id INT UNSIGNED NOT NULL`, `created_timestamp INT UNSIGNED NOT NULL DEFAULT 0`, `PRIMARY KEY (form_id, user_id)`, `KEY idx_user (user_id, created_timestamp)`; InnoDB, utf8mb4_unicode_ci. The shape of `comment_likes` (`decisions-made-schema-74.md`).
- No counter column on `forms`: the count is asked (measured 30 ms for a list of 10,000 records with 399,277 likes, MariaDB 10.11).
- Shape: one migration step of the open version with `install_create_table()`, in `get_tables()` and `baseline.sql`, run twice. A running site gets an empty table and nothing else.
- Only this table is approved. A kept counter, a follow table or a like by a visitor is asked of the owner first.

Related: docs/memory/workflow/decisions-made-schema-136.md, docs/memory/designer/record-likes-rules.md, docs/memory/workflow/decisions-made-product-415.md
