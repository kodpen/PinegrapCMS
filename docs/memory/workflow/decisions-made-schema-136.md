---
name: decisions-made-schema-136
description: Decisions made, schema part 136 (2026-12-28): the record_likes table for a member's like of a record, counted from its rows; following members is not part of it
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-135.md`.

## May a like of a record get a table? (owner, 2026-12-28, agent channel poll 11524, #19378)
- Before: a like belonged to a comment, never to the record itself, and a list could only be ordered by stars, comments or views. The entry on the Social Community template (#6296, `decisions-made-product-24.md`) had put likes of a record and following a member into one later plan, after 2026.11.0.
- Owner: "Evet, beğeni şimdi; takip sonra": likes of a record come in 2026.11.0; following a member stays for later and is not part of it.

## How did the architect settle the rest? (architect, 2026-12-28, channel message 11526)
- Table `record_likes`: `form_id INT UNSIGNED NOT NULL` (`forms.id`), `user_id INT UNSIGNED NOT NULL`, `created_timestamp INT UNSIGNED NOT NULL DEFAULT 0`; `PRIMARY KEY (form_id, user_id)`, `KEY idx_user (user_id, created_timestamp)`; InnoDB, the site's character set.
- The number is counted from the rows; no column keeps it.
- A list's sort field is called `record_like_count`: `number_of_likes` could be the name of a field on a running site.
- Likes from the Fediverse are a number of their own and are never added to it: a remote account is no member.
- Shape: one migration step of the open version with `install_create_table()`; no data is moved. A running site shows nothing until a designer switches it on.
- The `[SCHEME]` item: "record_likes table".

Related: docs/memory/workflow/decisions-made-schema-135.md, docs/memory/designer/record-likes.md
