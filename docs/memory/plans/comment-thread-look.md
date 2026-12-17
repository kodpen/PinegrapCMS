---
name: comment-thread-look
description: Plan (owner 2026-12-16): the comments widget's thread as on social sites: replies under a comment, a reply box in place, members' likes, an action row, own edit, a new starter layout; steps CTL1-CTL7
priority: 5
---

## What is it for?
- Owner (2026-12-16, agent channel message 2963): `workflow/decisions-made-product-245.md`; the likes' table: `workflow/decisions-made-schema-74.md`.
- How each part is put together: `plans/comment-thread-look-server.md` (CTL1, CTL5) and `plans/comment-thread-look-widget.md` (CTL2, CTL3, CTL4, CTL6).

## What holds for every step?
- The comments widget only (`designer/comments-widget.md` first, then the `comments-widget-*` file of the part); the classic comments block keeps its HTML byte for byte (`designer/comment-thread-rules.md`).
- Every new piece is a binding, a token or a flag the designer places, moves and styles, listed for `php tools/check_bindings.php`; nothing is printed that a design did not place.
- Every new behaviour is an option of the widget row (`pg_comments_widget_options()`), off or as today when the stored options lack it: a placed widget changes nothing until its switch is turned.
- It works without script: a control is a link or a form that the script then answers in place.
- A change of the starter layout goes into its three places at once (`comments-widget.md`, "Where is the default layout?").
- No schema but the one step of CTL1. Texts through `_sdT()` in the designer, `lang()` on the site, Turkish by `tools/tr_add.php`.

## The steps (claim as `[plan:comment-thread-look] CTL1 — …`)
The plan's holder marks lines `free`; a line without the word waits. A `free` line that says "after" is given out once the steps it names have landed.

- CTL1 (M) `free` Likes on the server: the schema step, the like's rule and its door, the counts kept right, a member's likes in their data export and erasure, `like_count` on the Site API's Comment. Tests of the rule, red first; the step run twice on a dev database. The PR names the `[SCHEME]` item.
- CTL2 (M) `free` Replies in place: the reply box under the comment answered, replies closed behind "View N replies", "Show more comments". Tests of the order and of what is closed. Screen check: the widget's panel, and a page at 1440 and 390 px, with and without script.
- CTL3 (M) after CTL1 and CTL2: likes in the widget: the switch, the button, the count, the canvas state. Screen check as CTL2, signed in and out.
- CTL4 (S) `free` after CTL3: the short time and the device's share. Screen check: a phone's width.
- CTL5 (M) `free` after CTL4: the writer's own Edit and Delete, the "Edited" mark. Tests of who may, red first. Screen check: own and another's comment, a page that holds comments for approval.
- CTL6 (M) `free` after CTL5: the new starter layout, a new widget's options, "Switch to the new layout". Screen check: a new widget, a designed one before and after the button, dark, 390 px.
- CTL7 (S) after all: close-out, by the architect: the `comments-widget-*` files corrected, `designer/comments-widget-thread-look.md` written, the `[NEW]` line named, the plan's three files deleted.

Related: docs/memory/plans/comment-thread-look-server.md, docs/memory/plans/comment-thread-look-widget.md
