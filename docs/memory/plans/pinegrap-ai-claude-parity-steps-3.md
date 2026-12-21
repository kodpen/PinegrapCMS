---
name: pinegrap-ai-claude-parity-steps-3
description: Steps PP9-PP12 of plans/pinegrap-ai-claude-parity.md: the census of what an answer leaves unfinished, "Watch my screen" as text, looking again while working, the screen as a picture
---

## What does PP9 change?
- Owner (2026-12-21, `workflow/decisions-made-product-271.md`): the gaps are found by us. First case: #17206.
- A census, no product change: every thing an answer can carry (each change type of `ws_talk_change_card()`, a draft, a picture, a link button) on every place it is drawn: the panel's Assistant column, the Workspace talk, a channel answer, the Studio's Assistant, the Canvas tab, the dashboard card.
- For each pair: can the person finish it there, and if not, does a link take them to where they can. Kept as a memory file's table; each dead end becomes a `bug` issue.
- A test holds it: every change type has an action or an address on every place; a type added later fails until placed.

## What does PP10 change?
- Head of the panel's Assistant column: an icon button "Watch my screen" (an eye) beside "Open in Workspace". Off for everybody; kept for the session as the chosen assistant is. While on, the Context row shows a pill "Watching this screen" with "Stop".
- While on, a line carries what the screen shows, built by a script of its own: the open dialog or drawer first, then headings, a table's visible rows, each field's label and value as typed (unsaved too), buttons and links by label, the focused element.
- Never read: a password field, a field or screen marked secret (one mark, `data-pg-secret`, put on the key, token and secret fields in this step), hidden inputs, the column itself, another origin's frame. A secret screen sends its name only.
- Server (`assistant_talk_screen_view.php`): the text is a data block of the brief beside the screen block, one value a line, at most 12,000 characters with "N more" where cut; both assistants get it; it counts in the Context figure's "This screen".
- Off, `workspace/assistant-screen-block.md` holds as it is. About 800 lines; no schema.

## What does PP11 change?
- A tool `look_at_screen` (`ai_screen.php`), offered only while the switch is on: the request leaves a mark, the column's next sync answers with a fresh text, the tool waits a few seconds for it.
- With the column shut or the switch off it answers that the screen cannot be seen; it never turns the switch on.
- Owner (2026-12-21, agent channel message 4842): the text alone is below what he expected; an answer took the focused button for the mouse pointer. So the text also names the element under the pointer ("Pointer over", from the last pointer move; none on touch) and calls the other line keyboard focus.
- The PR says what one screen's text takes of the Context figure on the dashboard (91% in his picture, cause not measured); if most of it, the 12,000 character limit is lowered.
- After PP10. About 600 lines; no schema.

## What does PP12 change?
- The button's menu gains "Also as a picture": the browser's own screen sharing, asked for this tab. One frame a line and a look, scaled to 1,568 px, sent as an image part.
- Before a frame is taken the fields marked secret are covered; a secret screen gives no frame. Stopping the sharing in the browser turns the picture off; the text stays.
- The frame is asked with the pointer drawn in it, and the brief says the assistant now sees the screen itself.
- After PP2 (image input) and PP10. About 600 lines; no schema.

## What do they leave out?
- The Workspace screen and the Studio (their Assistant is drawn apart): a later step, after the first trial.
- No recording: a text or a frame lives with its request as a line's file does.
