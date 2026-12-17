---
name: comment-likes-own-hunt
description: Bug hunt of comment likes and the writer's own edit and delete (2026-12-17, #16112): a deleted account's comments, the bell line after an edit, what read clean, what was left
module: comment_own
---

## What was the area?
- `comment_like.php`, `comment_own.php`, `includes/fn/comment_likes.php`, `includes/fn/comment_own.php`, the comments widget's like and own-edit rows, `init_comment_actions()` in `frontend.src.js`, notifications, account delete and erasure, the Site API comment resource.
- Not read again: comments and reviews in general (`comments-reviews-hunt.md`, `page-comments-hunt.md`).

## What did it fix?
- A deleted account stayed the writer of its comments: `pg_user_delete()` left `comments.created_user_id`, and a later account given the same id (MySQL 5.7 after a restart) counted as their writer for Edit and Delete. The delete now sets it to 0; the name stays.
- An own edit left the replaced words in the moderators' bell (`notifications.title` of the `new_comment` line). `pg_comment_own_save()` writes the new words there, cut to 256 characters.
- Tests: `tests/comment_own_edit_test.php`.

## What read clean?
- `send_to` on both doors (`pg_safe_redirect_path()`, fragment cut, host fixed); token, single values, oversize body, JSON and form answers.
- The like rule (sign-in, read access, switch, held or scheduled, own), the limit after the rule, the like and count in one transaction with `INSERT IGNORE`, the count never below 0, every delete path forgetting likes.
- The own rule (another's comment, review, question, closed thread), `created_user_id` in the UPDATE and DELETE WHERE, a held edit back to approval, the edited words escaped where drawn.
- Widget controls only where the rule allows; the script falls back to the plain post; API `like_count` read only; every POST on the firewall's sensitive allowance.

## What was left?
- Accounts deleted before #16112 keep their id on their comments; clearing them needs an upgrade step.

Related: docs/memory/designer/comment-own-edit.md, docs/memory/designer/comment-likes.md
