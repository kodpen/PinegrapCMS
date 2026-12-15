---
name: assistant-talk-panel
description: Plan assistant-talk, steps AT4a and AT4b, part 1: the panel's Assistant as a docked third column, when it docks and when it covers, what keeps it open, its head, about line, talk and writing box
priority: 6
---

## Where does it stand?
- Sheet 1, boards B, C and I (`assistant-talk-drawing.md`). The top bar's button `#ask_toggle` (`ui/panel-ask-top-bar.md`) becomes a toggle (`aria-pressed`) of a column `aside#assistant_panel` at the screen's right edge, below the top bar, the screen's full height; only its talk scrolls.
- From 1200 px it docks: the page narrows by the column's width, `clamp(18rem, 24vw, 22.5rem)`, and nothing lies over it. From 768 to 1199 px the same column lies over the page's right edge, because a panel screen's layouts follow the window's width. Below 768 px it covers the screen with a back arrow in the head (board I), opened from the account menu's item.
- Open or shut is kept for the person's session by one `api.php` action (`assistant_panel_state`, token, no query on a screen load): `output_header()` prints the open column and the body's class itself, so a screen change shows it with no jump.
- Owner (2026-12-15): it is a panel stuck to the screen's edge, never a card or a drawer. At every width: square corners, no shadow round it, no gap to the top bar or to the screen's right and bottom edge; its one line is the left one. A board that shows it alone shows a cut of this column.
- Not drawn in toolbar mode, in the Page Design Studio or the Artifact Canvas (their own tab). On the Workspace screen the button opens the talk's row there (AT8) instead.
- Drawn for whom the button is drawn today (`pg_panel_ask_shown()`), with AT10's right, read from the row `validate_user()` has loaded: no query of its own on a screen load.

## How is it put together?
- Head: the title "Assistant"; icon buttons "Open in Workspace" (a member of the Workspace only), "More" (a menu; AT5 fills it) and Close.
- About line, only on a screen that names itself: the tag "About", the record's or the screen's name (`pg_panel_ask_subject()`, `pg_panel_ask_view()`), a close button that takes it off the next line. The chips of `ui/panel-ask-record.md` and `ui/panel-ask-view.md` become this line.
- The talk: a day line; a place line when the place changes; lines asked in another place as one folded row "Studio · Home page · 6 lines" that opens them; the person's words in a filled bubble at the right; the answer as plain text at the left. The newest 30 lines, "Show earlier" above them.
- The writing box, one rounded box always in reach: the field "Ask the assistant", then a row with "+" ("Add a file", the Workspace's upload), the assistant's picture and name (AT6 makes it the picker), room for AT5's ring, and the round Send, which is Stop while a request of the talk runs.
- Under the box one quiet line: "Only you see this · type / for commands".
- Parts from Design examples: the icon button, `pg-button-quiet`, the tag, the menu, the result line. The layout rules of `talk.css` move into a section "Assistant" of `backend.src.css`; no colour or size of its own.

## Which step builds what?
- The step was cut in two for its size (about 1,650 product lines). AT4a builds everything here and in the states file but AT4b's parts: its talk shows lines asked in another place whole under their place line, its writing box has no "+", its More menu is an empty holder until AT5, and it needs no action of AT3.
- AT4b adds the folded row, "+" with the Workspace's upload, and the bell's line with the store that feeds it; it completes `ui/assistant-panel.md`, which AT4a starts.

## Where is the rest?
- The states and their words, the code's files, what must not be skipped and the screen check: `assistant-talk-panel-states.md`.
