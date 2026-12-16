---
name: decisions-made-schema-74
description: Decisions list, schema part 74 (2026-12-16): the comment_likes table and comments.like_count for a member's like of a comment, as the owner allowed them
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-73.md`.

## May a comment's likes get a table and a column? (owner, 2026-12-16, poll of agent channel message 2965)
- Asked for plan `comment-thread-look`: "yeni tablo comment_likes (yorum, kişi, zaman; yorum + kişi tekil) ve comments tablosuna like_count sütunu", with who may like. Offered: signed-in members only; everybody, with a cookie and a hash of the address; no likes for now. Owner: "Yalnız giriş yapmış üyeler".
- Table `comment_likes`: `comment_id INT UNSIGNED NOT NULL`, `user_id INT UNSIGNED NOT NULL`, `created_timestamp INT UNSIGNED NOT NULL DEFAULT 0`; `PRIMARY KEY (comment_id, user_id)`, `KEY idx_user (user_id, created_timestamp)`; InnoDB, the site's character set.
- Column `comments.like_count INT UNSIGNED NOT NULL DEFAULT 0`: the number shown, so a thread's draw counts nothing.
- One sub-step of the open version with the `install_*` helpers; the table listed in `get_tables()` and the baseline. Old comments read 0; no data is moved.
- Nothing of a visitor who is not signed in is stored: no cookie, no address.
- The `[SCHEME]` item: "comment_likes table and comments.like_count".

Related: docs/memory/workflow/decisions-made.md, docs/memory/plans/comment-thread-look.md
