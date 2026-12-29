---
name: comments-widget-likes
description: Comments widget, likes (comment-thread-look CTL3): the Likes switch, the comment_like control, __comment_like_count, the liked flags, the no-script form, the script, the canvas
module: widgets_comments
---

## Which switch turns it on?
- `likes` in `pg_comments_widget_options()` (true, '1' or 1 through `pg_comment_likes_switch()`; default false). Panel, Display: the switch "Likes" after "A long thread", not for questions.
- The thread takes likes only when `pg_comment_likes_page_decision()` agrees (every comments widget the page reaches has it on, no classic block): the rule the door `comment_like.php` asks ([[comment-likes]]). Never for questions, the search index, a recent list or an e-mail.
- On, `pg_comments_rows()` gets `'likes' => true` and reads `comments.like_count` (0 before the step); the member's likes of the drawn comments are read in one query.

## What does a comment draw?
- `pg_comments_widget_like_row($row, $likes_on, $user_id, $liked_ids)` (pure): count, liked, control. Control on a published comment for a visitor signed out or a member who did not write it; the writer sees only the count.
- Token `__comment_like_count` ('' at none or while off); row flags `comment_has_likes`, `comment_liked_by_me` (20 row flags with the own-edit pair, [[comments-widget-own-edit]]).
- Action `comment_like` on a link or a button inside a comment (outside one it is dropped), wrapped under the internal flag `pg_comment_like_ok`: `_pg_comments_like_control()`.

## How does it work without script?
- Member (`like_mode` press): the control sits in `<form class="d-inline" method="post" action=".../comment_like.php" data-pg-comment-like-form="<id>" data-pg-comment-url="<permalink>">` with comment_id, action like|unlike (internal token `pg_comment_like_action`), the token and send_to. A button is `type="submit"`; a link goes to the comment's permalink with `role="button"`, so a link likes only with script.
- The control carries `data-pg-comment-like="<id>"` and `aria-pressed` (internal token `pg_comment_like_pressed`); a pressed one gets the class `pg-comment-liked` (`pg_comments_like_pressed_class()` after the row is filled).
- Signed out (`like_mode` sign_in): a link to the sign-in page (`pg_comments_widget_login_url($page_id, $back)`) back to `#c-<id>`; a button in a GET form to that page. `pg_comments_widget_like_sign_in()` writes `^^__comment_id^^` in place of the PGLIKECID marker; a caret of the address goes as %5E so no other token fills into it.

## What does the script do?
- `software.init_comment_actions()` (frontend.src.js and the hand-made min twin): a submit of the like form or a click on its link posts it with `X-Requested-With: XMLHttpRequest`, sets the action, `aria-pressed` and the class from the answer, then fetches the comment's permalink and swaps the row `#c-<id>` (kept open and in its list), so the count and every part shown by the flags follow.
- A row holding the moved comment form is not swapped. A refusal sends the form the plain way, whose page says why; no answer at all stays (`ui/request-fails-silent-hunt.md`).

## What does the canvas do?
- `_sdCommentsBindingOff()`: the control, `__comment_like_count` and the two flags fade with "Off — Likes is off in the widget" (questions: "Off — questions take no likes"); the control only inside a comment, a link or a button.
- Samples with the switch on: the reply liked by the member (3), the rated one (12); card sample `__comment_like_count` 12. Recent lists switch the action, token and flags off (PHP and JS twin).

## How was it checked?
- `tests/comments_widget_test.php` (like row, pressed class, sign-in address, draw in each mode, canvas fades, script markers), `comments_widget_designer_test.php` (switch, samples), `comment_thread_rules_test.php` (the column), `comments_recent_test.php`.

Related: docs/memory/designer/comment-likes.md, docs/memory/designer/comments-widget-replies-in-place.md, docs/memory/plans/comment-thread-look-widget.md
