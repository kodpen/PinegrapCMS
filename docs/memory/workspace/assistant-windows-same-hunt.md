---
name: assistant-windows-same-hunt
description: Bug hunt of what every assistant window makes and proposes alike (2026-12-28): a channel, a task, a note and the Studio; what was looked at, what was fixed, what was left
---

## What was the area?
- What `plans/assistant-windows-same-tools.md` (AW1-AW5) brought: a picture, a video and a document in a channel, a discussion and a direct message; proposals, drawn things and a page's content and design on a task and in a note; reading, proposals, canvas, video, document and voice in the Studio.
- The same six wishes (picture, short video, document, a product's price, a page's banner, a task) were asked on a sandbox with a stand-in for the model, at 1440 and 390 px.

## What was fixed (PR #22812)?
- After "New conversation" the talk showed no row for a video or a picture a note's request was still making: `ws_talk_pieces_since()`.
- What a note's request added to its line together with the answer appeared in an open column only after a reload: `ws_ai_note_line_grows()`.
- A picture or video refused by an archived channel said "no panel tab was open"; it names the channel and the lost right now.
- A canvas a stopped run had already put on a task or into the talk stayed a white file: `ws_talk_piece_of_canvas()` lets its picture in, the rights are still asked.
- Waiting cards of a note were hidden in the folded row "Studio · page · n lines": `rows()` in `pg_assistant_talk.js`.
- The list of notes said "Claude answered" whoever was asked: `claude_says` of `ws_note_news_map()`.
- The Studio's tab folded an applied change's line, and the lines after it, under a place without a name: a tag without words is no place in `pg_design_ai_tab_lines()`.

## What was read clean?
- Channel: "Draw again" and Apply pressed by another person, one card pressed by two one after the other, an archived channel's cards.
- Task: a deleted and restored task while the request runs, a stopped request.
- Note: a shared note, a note locked while the request runs, print and the Markdown and Word files.
- The permission card in the talk, a channel, a task and a note; the cards after a reload and with the panel in English (a stored line keeps the language it was written in).
- The Canvas's Assistant tab, the panel's column, the Studio's Apply beside a record's card.
- `assistant_windows.php` against the routes Claude calls over the Site API: they agree (Claude makes no video, a recorded choice).

## What was left?
- The piece of a person who left the channel waits until its day ends, then goes.
- Of two cards of the same permission the second says the request is to be written again, though the first press already gave the permission.
- Two exactly simultaneous presses on one page proposal, and a proposal Claude made in a request that then failed, were read in code only.
- Not walked: a page published by another person while the Studio is open, a deactivated asker (`ws_ai_viewer()` answers null, read only).

Related: assistant-windows-list.md, assistant-made-where-asked-hunt.md, assistant-task-note-proposals.md
