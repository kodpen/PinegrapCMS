---
name: record-likes-page
description: The like on a record page: the Form Item View's Likes switch, the action record_like, the token record_like_count, the two conditions, the script, the "Like Button" part
module: record_likes
---

## How does a designer add a like?
- Detail View Settings of a Form Item View, switch "Likes" (key `likes`, off), and the part "Like Button" from the Components list ("Parts of <widget>", `_sdPartRecordLike()`; with the view itself selected the list leaves out parts with a button, so the hint says to click inside the layout): a button and the count beside it. By hand: a link or a button with the action "Like the record" (`record_like`).
- Values: `record_like_count` (formatted, '' at none). Conditions: `record_has_likes`, `record_liked_by_me`; "Show only when a value…" `record_like_count` "is not empty" counts as the first. The control's own words may be the number.
- A form's own field named `record_like_count` keeps the name (`pg_sw_form_field_wins()` and `_SW_FORM_FIELD_WINS`).

## What does the site draw?
- `pg_record_like_mode()`, for the Preview's chosen visitor there: `press` for a member, `sign_in` for a visitor (a link or a GET form to the sign-in page, back to the record), '' for none: switch off, an e-mail, the search index, no table, or a widget that is not the page's first Form Item View, because `record_like.php` reads the first one's rules.
- `pg_record_like_bindings()` wires the tree before the visibility marks; the control is `_pg_like_control()`, shared with the comments widget. A control inside another form or inside a list of the record's goes. A button works without the script: it sends its form and comes back.
- `ended`, for everybody, after the last day (`likes_until`): the first control's place says "Voting has ended." (class `pg-record-likes-ended`), the other controls go, the count and the two conditions stay. A stored page ends with the site's day (`pg_page_cache_ends()`), so none shows the control longer.
- The member who sent the record sees the count and no control. A record only staff see, or none, shows neither.
- The count and the member's own like are one query (`pg_record_like_state()`), run only when the layout shows something of them.

## How does the page change without a reload?
- `assets/js/pg_record_like.js` (6 KB, ES5, no jQuery) is added only to a page with a control a member may press (`pg_record_like_inject()`), not put into `frontend.src.js`, which every page loads.
- An element under one of the two conditions stands between `<!--pg-like:has:N-->` (or `mine`) and `<!--/pg-like:N-->`; while not shown it waits in a `<template>`. `pg_record_like_finish()` writes them, the script moves them. A visitor's page has no marks.
- A pressed control has `aria-pressed="true"` and the classes `pg-record-liked` and `active`. `active` is what Bootstrap draws as pressed, so no stylesheet is needed: `pg_carousel_layout.css` is not on a record page, and a rule put there did nothing.
- A refused request sends the form the plain way, whose page says why; one without an answer asks `pg_send_once.js` first (`pg-send-lost`), which says that there is no connection and keeps the page.

## What does the canvas show?
- `_sdRecordLikeOff()`: "Off — Likes is off in the widget"; "Off — voting has ended" on the control, by the computer's day; a control that is neither a link nor a button, inside a form, or inside a list fades with its reason.

## What does it cost?
- MariaDB 10.11, 1,234 likes on the record (2026-12-28): 1 query more for a member and 4 for a visitor than the same page with the switch off, no measurable time (about 20 ms both). Since 2026-12-31 one small query more where the layout names `record_like_count`: whether the form has a field of that name.

## Tests?
- `tests/record_likes_widget_test.php`: the tree per state, the script in Node, the canvas reasons.

Related: docs/memory/designer/record-likes-rules.md, docs/memory/designer/comment-likes.md
