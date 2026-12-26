---
name: comments-list-answer-count
description: How the Comments list, the unanswered count and the Question markup read answers, and why no subquery on comments.answer_of runs once per comment (MySQL reads the whole table)
module: comment_list_edit, product_questions
---

## How does the Comments list know how many answers a question has?
- One grouped read of the answers (kind `answer`) joined to the comments in `pg_comment_list_sql()`: for the ids of a batch (`ui/comment-list-paging.md`) or for one comment (quick edit, Delete Selected); without ids, `answer_of > 0`. The count shows only as the Question badge (answered or not); the list neither sorts nor filters by it.
- Every answer counts, published or not.

## Why not a subquery for each comment?
- MySQL judges `idx_answer_of` useless while every `answer_of` is 0, as after the update from 2026.4.10, and reads the whole table for each run of `answers.answer_of = comments.id`. The list took 4 s with 5,000 comments and 63 s with 20,000 on MySQL 8.0; now 0.05 s and 0.24 s (#21009, PR #21021). MariaDB used the index all along.
- `answer_of > 0` is the part that helps: a range over `idx_answer_of` that is empty when there are no answers. No `FORCE INDEX`, no other index.

## Which other reads had the same fault?
- `pg_product_question_unanswered_sql()` (the count beside the filter, and the Unanswered questions filter): `NOT EXISTS` ran once per question on MySQL 5.7 (3.5 s with 5,000 questions and no answer). It is `NOT IN` over the answered ids, read once; `answer_of` is `NOT NULL`, so `NOT IN` is safe.
- `pg_product_question_jsonld()` (the product page's Question markup): 0.1 s on MySQL for a product with 42 published questions and no answer in the table; its join names `answer_of > 0` too.
- Reads by one id (`answer_of = '7'`) are fast on every server.

## How was it measured?
- MySQL 5.7.44, 8.0.46, 8.4.6 and MariaDB 10.11 (2026-12-25): 1, 100, 5,000 and 20,000 comments without answers, 5,000 questions without answers, and 20,000 comments with 6,000 questions and 5,000 answers; the same rows and counts before and after on each.

Related: docs/memory/designer/product-questions.md, docs/memory/ui/list-table-quick-edit-comments.md, docs/memory/data/comments-table.md
