---
name: comments-widget-replies-in-place
description: Comments widget, replies in place (comment-thread-look CTL2): the reply box under the comment, replies closed behind "View N more replies", "Show more comments"; options, bindings, the browser's part
module: widgets_comments
---

## Which options switch it on?
- Three of `pg_comments_widget_options()` (JS `_sdCommentsDisplaySect()`), each as before when the stored options lack it: `reply_box` foot|under (default foot), `replies_shown` 0|2|3|5 (0 = all), `long_thread` pages|more (only with `per_page` set).
- Panel, Display: "Reply box" (not for questions), "Replies shown at first" (threaded or questions), after "Comments per page" "A long thread" (only with pages).

## How does the reply box open under the comment?
- The form gets `data-pg-comment-reply-box="under"`. `software.init_comment_actions()` (frontend.src.js and the hand-made min twin) moves the one form on Reply into the row's `comment_reply_place` node (section binding; the server writes `data-pg-comment-reply-place="<id>"` on it), else right after the row `#c-<id>`; a hidden `data-pg-comment-form-home` marker keeps its place and Cancel puts it back. A form answering a comment as the page opens (refused reply, `?reply_to=`) moves too.
- Without script, Reply still goes to `?reply_to=<id>#software_add_comment`. No form drawn: nothing moves. The place outside a comment is dropped; with the box at the foot it is a plain box.

## How are replies closed?
- `pg_comments_widget_close_replies($entries, $shown, $open_id, $keep_id)` (pure), after paging, threaded only, never for the search index: per unit the first `$shown` replies open, the rest `closed` (the unit's root id), counted in the root's `closed_replies`. `?comment_replies=<root>` opens a unit (and picks its page); the reply `?comment=` names (a permalink, the comment just written) and its parents stay open.
- A closed row gets `hidden`, `d-none` and `data-pg-comment-closed="<root>"` (`pg_comments_row_attrs()`).
- Row flag `comment_has_closed_replies` (16 row flags), tokens `__comment_closed_replies` (count, '' at none) and `__comment_replies_url` (the page without `comment`, `comment_replies`, `reply_to` and the page parameter, plus `comment_replies=<id>#c-<id>`).
- Action `comment_open_replies` on a link or button in the loop: href `^^__comment_replies_url^^`, `data-pg-comment-open-replies="<id>"`, drawn only under the flag; the script unhides the rows and hides the control. `comment_replies` is a reserved URL parameter (`pg_sw_url_param_reserved()` and the JS twin).

## How does "Show more comments" work?
- `long_thread` more: the `comment_pagination` section holds `pg_comments_widget_more_html()` (a `.pg-comments-more` box, a link to the next page with `data-pg-comments-more="<list anchor>"`), '' on the last page. Every row then carries `data-pg-comment-list="<anchor>"` (draw's `list_rows`).
- The script fetches the link, appends the next page's rows after the last row of the list (a row whose id is already in the page is skipped), takes the next link's address or removes the box; a failed read follows the link. Without script the link opens the next page.
- A design that built its page links as a list keeps them.

## What does the canvas do?
- `_sdCommentsBindingOff()` fades the control unless replies are threaded with 2, 3 or 5 shown, the place unless the box is Under the comment; both only inside a comment. Recent lists switch the new action, section, tokens and flag off (`pg_comments_mode_off_bindings()` and twin).

## How was it checked?
- `tests/comments_widget_test.php` (options, closing, row attrs, more link, draw, script markers, canvas fades), `comments_widget_designer_test.php` (panel rows), `comments_recent_test.php`.

Related: docs/memory/designer/comments-widget-replies.md, docs/memory/designer/comments-widget-pages.md, docs/memory/plans/comment-thread-look-widget.md
