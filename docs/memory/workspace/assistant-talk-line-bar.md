---
name: assistant-talk-line-bar
description: A talk line's bar and menu (reaction, Reply, Copy, Edit), the reply's box hooked to the bubble, "Replying to" over the field, and what the assistant is told of a reply
---

## What does a line of the talk carry?
- `pg_assistant_talk.js` `lineRow()` wraps every line of the person or the assistant (not a quiet line) in `.pg-assistant-line` (`-me` at the right, `-answer` the column): the reply's box, the bubble or answer, its reactions, its bar.
- Bar (`.pg-assistant-tools`, `role="toolbar"`; `.pg-assistant-bar` is the Context meter's): the reaction picker (the six quick emojis, `ws_reaction_quick()`), Reply, Copy. When and where it shows: `assistant-talk-line-bar-show.md`.
- Menu (`.pg-assistant-ctx.menu`): right click, a 550 ms long press, the menu key or Shift+F10 (placed at the line); the emoji row on top, then Reply and Copy. Keys taken on the window in capture (`ui/own-menu-dropdown-keydown.md`); Escape and Tab close it and give focus back. It opens in the window the talk sits in: `ui/assistant-column-floating-parts.md`.
- On the person's own line also Edit (`assistant-talk-line-edit.md`); no Delete, Copy as reference, task or discussion entry.
- Owner (2026-12-16): "asistan sohbetlerinde sağ tık menüsü yok beğenme, kopyalama, düzenleme (düzenleme kanaldaki gibi olur ajan yanıt vermeyi erteler) yanıtlama. bunları da plana ekleyelim." Built by #15819, Edit by #15850.
- Up and Down move between lines; the newest line holds the Tab stop.

## How are reactions and Copy done?
- A reaction is the Workspace's `ws_react` (classed `message` for a talk); it asks nobody. The line comes back with its `reactions` (`ws_reactions_map()` groups) and is drawn as chips (`.pg-assistant-react`, `.is-mine`), who in the tooltip.
- Copy writes the line's words as plain text (a block a line) to the clipboard and says "Copied." to a screen reader; a line of a file alone copies the file's name (before #15901 it wrote an empty text over the clipboard).

## How is a reply sent and drawn?
- Reply puts "Replying to {name}: {first words}" over the field (`.pg-assistant-reply`, close button, Escape); the next line sends `parent_id` with `assistant_talk_send` (and `assistant_talk_attach` for a file of this device; a copy from the file manager goes without it). "Go on" never replies.
- `ws_talk_line()` carries `parent` (`ws_talk_line_quote()`: id, name, excerpt of 90, deleted), `reactions`, `can_react`. `ws_talk_line_quotes()` reads the answered lines of a page once, any line of the same talk however old.
- The box (`.pg-assistant-replyto` > `.pg-assistant-quote`): the box of `reply-box-channel.md`, ending at the bubble's right edge, the hook from its lower right into the bubble's top. A click brings a drawn line into view (`.is-flash`); a deleted one reads "An earlier message".
- An assistant's answer is never a reply (`ws_talk_answer_send()` sets no parent); it stays the talk's next line.

## What is the assistant told of a reply?
- `ws_talk_told_parts()` adds, after the conversation block, a data block `replying_to` from `ws_talk_reply_told(ws_talk_reply_line())`: "Line id · time · Person/Assistant:" and the words whole up to 4,000 characters (`WS_TALK_TOLD_WHOLE`), only a line since the last New conversation; a deleted line is said to be gone. Pinegrap AI and Claude both.
- Tests: `tests/workspace_assistant_talk_told_test.php`, `tests/assistant_panel_test.php`.
