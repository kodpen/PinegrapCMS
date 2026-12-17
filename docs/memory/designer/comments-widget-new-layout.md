---
name: comments-widget-new-layout
description: Comments widget, the thread look's starter (comment-thread-look CTL6): a comment's parts, a new widget's options, "Switch to the new layout" and Undo, the picture token
module: widgets_comments
---

## What does the starter draw?
- `pg_comments_default_tree()` (`_pg_comments_starter_tree('thread')`, comment from `_pg_comments_thread_comment()`) and the twin `_buildStarterTree('comments')`: the writer's picture (40 px, 32 px for a reply) beside "Comment Bubble", a `bg-body-tertiary rounded-4` box with the name line, quote (flat only), words, photo, file and "Like Count" at its right foot.
- Under the box "Comment Actions": Like, Reply, Share, the time (`__comment_time`), "edited" (key `edited`: `Edited` is a revision's "Düzenleme"), the writer's Edit and Delete; then "View Replies" (a sentence link "View {var:1} more replies") and "Reply Box Place". A reply is set in by "Reply Indent" (`ms-4`).
- The heading, list, form, watch box and staff controls are the earlier layout's. Site output: Bootstrap 5.3.8 classes only, plus `.pg-comment-like.pg-comment-liked` (primary colour) in `pg_carousel_layout.css` (v8), loaded when the output holds `pg-comment-like` (`pg_sw_parts_css()`); a designed widget's controls lack the class and keep their look.

## What is the picture?
- Token `__comment_avatar_url` (Comment links group): the member's contact photo (`pg_comments_widget_photos()`, one query for the drawn writers, only when the tree binds the token), else `pg_comments_avatar_url()`: the first letter of the shown name on `pg_initials_avatar_url()`'s circle, coloured by the account (`user-<id>`) or the name. An e-mail gets the letter picture (a data: address, which some mail clients hide).
- Canvas: the card draws Jane Cooper's letter, each sample its own name's (`_sdAvatarSample(name, true)`).

## What options does a new widget get?
- `pg_comments_widget_new_look_options()` / `_sdCommentsNewLookOptions()`: `look` thread, `layout` threaded, `max_depth` 2, `reply_box` under, `replies_shown` 3, `time` ago, `likes` true; `own_edit` stays off until chosen. `_swTypeDefaults()` adds them when none of order, featured, layout, max_depth, per_page is set (every path that makes a widget from the starter: palette, Make designable, a sketch, a layout offer); the bulk move from classic regions (`pg_ltd_widget_config()`) too.
- `look` is the panel's alone: `pg_comments_widget_options()` leaves it out (the design templates' tests compare that array whole).

## How does a designed widget move to it?
- Panel, Display, top: "Switch to the new layout" (`#sd-cmt-new-look`), shown while `look` is not thread and the widget does not show questions. `_sdCommentsSwitchLook()` asks (pgConfirm, primary "Use the new layout": the layout is replaced on every page showing it, Undo brings it back), then puts the starter tree in the cache (dirty, saved with the page) and writes the options at once.
- One undo step: the history entry carries `cfgStep` {sid, before, after}; `undo()`/`redo()` write the options back through `_sdCommentsCfgStep()` (the panel's `_patchSysCfg`, kept in `_sdPatchSysCfgOut`). A key the widget lacked is removed again.
- Until pressed a widget keeps its tree and options (owner 2026-12-16, `workflow/decisions-made-product-245.md`); design templates ship explicit trees and are not touched.

## How was it checked?
- `tests/comments_widget_test.php` (starter twins, picture, classic fallback), `comments_widget_designer_test.php` (new options, switch wiring), `legacy_to_designer_plan_test.php`.

Related: docs/memory/designer/comments-widget.md, docs/memory/plans/comment-thread-look-widget.md
