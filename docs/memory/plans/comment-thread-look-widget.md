---
name: comment-thread-look-widget
description: Plan comment-thread-look, steps CTL2, CTL3, CTL4, CTL6: the reply box in place, closed replies, Show more comments, the like control, the short time, share, the new starter layout
---

## The widget's panel
- Display gains, under Replies and Reply depth, in this order: "Reply box" (At the foot of the thread / Under the comment), "Replies shown at first" (All / 2 / 3 / 5), "A long thread" (Page numbers / Show more comments, only with Comments per page set), "Time" (Date / How long ago), then the switches "Likes" and "Writers edit their comments". Selects and switches as the section's own, each with one line of help.

## Replies in place (CTL2)
- "Under the comment": Reply moves the widget's one form under the comment it answers, with "Replying to {name}" and Cancel, which puts it back. Without script the link goes to the form at the foot as today. Where a design has no form, nothing moves.
- "Replies shown at first": a comment with more replies draws the first ones and a control "View {n} more replies"; the others are in the page, hidden. The control is a link that draws the thread with that comment open; the script opens it in place. A reply named by `?comment=` or just written is always shown.
- "Show more comments": the page links give way to one control that draws the next page under the list; without script it is the next page's link.
- New bindings: the place the form moves to, the closed replies' control and its count; a flag for a comment with closed replies.

## Likes in the widget (CTL3)
- A binding for the like control (a button or a link, wired as Reply and Share are), a token for the count ('' at none), flags for "liked by me" and "has likes". The pressed control carries `aria-pressed` and a class the design styles.
- Signed out, the control leads to the sign-in page and back to the comment. On one's own comment only the count shows.
- The canvas draws the control with a sample count; with the switch off it is faded like any part that is off.

## The short time and Share (CTL4)
- A token for the time said as how long ago ("now", "5 min", "2 h", "3 d", from a week on the date), written into a `time` element with the full date as its title; the script keeps it fresh on a page left open.
- Share opens the device's own share sheet where the browser has one, else copies the link as today.

## The new starter layout (CTL6)
- A row: a round tile with the name's first letter (the member's picture where the site keeps one) at the left; beside it a soft rounded box with the name in bold, the staff badge, and the words; under the box one small line: Like · Reply · Share · the time · "Edited", and the like count at the box's right foot.
- Replies under their comment, set in, with a smaller tile; "View {n} more replies" as a quiet line; the reply box, when moved, sits at that level.
- A newly placed widget: this layout, Replies threaded, depth 2, the reply box under the comment, 3 replies shown, How long ago, Likes on; "Writers edit their comments" off until chosen.
- "Switch to the new layout" in the widget's panel, on a widget that has another: a confirm that says the present layout is replaced and can be brought back with Undo; it sets the layout and those options. Design templates' threads are not touched.

Related: docs/memory/plans/comment-thread-look.md
