---
name: comment-thread-look-server
description: Plan comment-thread-look, steps CTL1 and CTL5: a member's like of a comment (rule, door, counts, privacy, API) and the writer's own edit and delete of a comment
---

## Who may like which comment? (CTL1)
- A signed-in account that may read the thread's page, on a published comment that is not their own, where the page's comments widget has "Likes" on; once a comment, taken back by the same control. One pure rule function answers it, with the refusal's kind; the door and the widget both ask it.
- A page that draws the classic block, or a widget with the switch off, takes no like: the door refuses.

## How does a like reach the site? (CTL1)
- A new root file, `comment_like.php`, POST only, with the session's token: the comment's id and like or unlike. A script's call gets JSON (liked, the count as text); a plain form post is sent back to `#c-<id>` on the thread's page.
- At most 30 likes a minute a member (`waf/` README first); a refusal says one sentence.
- The row and `comments.like_count` change in one go; the count is never taken from the request.

## What keeps the counts right? (CTL1)
- Deleting a comment (staff, the API, a page's or a record's delete, the writer's own) deletes its likes. Deleting an account deletes its likes and lowers each count. Duplicate Page copies no likes: a copied comment starts at 0.
- A member's likes are part of their personal data export and of their erasure.
- `GET /comments` and a Comment of the Site API give `like_count`, read only; `php tools/check_api_schema.php`.
- No e-mail and no notification of a like.

## The writer's own Edit and Delete (CTL5)
- A signed-in member, on a comment they wrote (`created_user_id`), where the widget has "Writers edit their comments" on and the thread still takes comments. Never a product review or a question (`commerce/product-review-locked.md`), never a comment without an account.
- Edit changes the words only: not the name, the stars, the file or the comment answered. The same checks as a new comment's text. On a page that holds comments for approval an edited comment waits for approval again, and the writer is told so before saving.
- An edited comment shows "Edited" beside its time: its writer changed it after it was written (`last_modified_user_id` is the writer and the time is later). No column.
- Delete asks once ("Delete this comment?") and removes the comment, its file and its likes; replies stay and are drawn as today when their comment is gone. Counters and the record's submitter rules as a staff delete (`designer/comments-moderation-counters.md`).
- One door for both, POST with the token; the rule is one pure function the widget asks for each row.

Related: docs/memory/plans/comment-thread-look.md
