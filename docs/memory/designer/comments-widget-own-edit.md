---
name: comments-widget-own-edit
description: Comments widget, the writer's own Edit and Delete and the Edited mark (comment-thread-look CTL5): the own_edit switch, the actions, the flags, the form in place of the words, the script, the canvas
module: widgets_comments
---

## Which switch turns it on?
- `own_edit` in the widget row's `system_region_config` (true, '1' or 1, `pg_comment_own_switch()`), option `own_edit` of `pg_comments_widget_options()` (default false). Panel, Display: the switch "Writers edit their comments" after "Likes", not for questions.
- Who may: [[comment-own-edit]]. The widget asks that rule for each row (`$own_ok`), never for the search index, questions or the sample account of a Preview.

## Which templates ship with it on? (#19363, #19923)
- Forum `topic_replies` (1.5.5) and Social `post_comments` (1.1.9), with Edit and Delete beside Reply and the mark after the time. The moderators' link to Edit Comment is called "Moderate" there, since their own comment carries both. The other threads of both templates stay off.
- New sites only. An older site: the switch, and two links in the comment with the actions "Edit one's own comment" and "Delete one's own comment"; the line under the switch says so.
- Deleting an answered reply keeps its answers: after a reload they stand at the top level, without the quote. A thread that takes no comments, and a disabled member, get neither link.

## What does a comment draw?
- Actions `comment_edit_own`, `comment_delete_own` on a link or a button inside a comment, wrapped under the internal flag `pg_comment_own_ok`; outside a comment, or with the switch off, dropped.
- A link goes to `?comment_edit=<id>#c-<id>` / `?comment_delete=<id>#c-<id>` (internal tokens `pg_comment_own_edit_url|delete_url`); both carry `data-pg-comment-edit|delete` and `data-pg-comment-own-url`. A button works only with script, as Reply's.
- Row flags `comment_is_edited` (`pg_comment_own_edited()`: the comment's account changed it after writing it; the `edited` option of `pg_comments_rows()` reads `last_modified_user_id|timestamp`; no column) and `comment_is_mine` (the visitor may change it). 20 row flags.
- A staff approval writes staff as last modifier, so the mark goes; staff approving their own pending comment in the panel shows it.

## What is drawn while one is open?
- The address names an own comment: its `__comment_message_html` is `pg_comments_own_form_html()`, and that comment's page is drawn.
- Edit: a textarea with Save and Cancel; on a held page also "Once saved, your comment waits for approval again before others see it.". Delete: the words, "Delete this comment?", Delete and Cancel (the one question); Delete is `btn-primary` (a theme drew `btn-danger` pale).
- `comment_edit` and `comment_delete` are reserved address names (`widgets.php`) and left out of every link the thread draws, or a permalink would open the form again.

## What does the script do?
- `init_comment_actions()` (`frontend.src.js` and the hand-patched `frontend.min.js`): Edit or Delete draws the comment from its address in place and focuses the box or the button. The form posts with XHR: an edit draws the comment again from its permalink, a delete removes it; Cancel draws it again. A refusal sends the form the plain way; no answer stays.

## What does the canvas do?
- `_sdCommentsBindingOff()`: the actions and `comment_is_mine` fade with "Off — Writers edit their comments is off in the widget" (questions: "Off — questions keep their words"). The pending sample is the member's own and edited while the switch is on.
- Recent lists switch the actions and both flags off (PHP and JS twin).

## How was it checked?
- `tests/comment_own_edit_test.php`, `comments_widget_test.php` (flags, canvas fades), `comments_widget_designer_test.php` (switch).
- Sandbox 2026-12-17 (#15903): own and another's comment, a held page, script and no script, 1440 and 390 px, the editor's switch.

Related: docs/memory/designer/comment-own-edit.md, docs/memory/designer/comments-widget.md, docs/memory/plans/comment-thread-look-widget.md
