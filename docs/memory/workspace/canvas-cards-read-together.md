---
name: canvas-cards-read-together
description: How the cards of live pages and joined canvases on a page of messages are read once (versions, bound tables, shares) while each card still asks the reader's right to each table
---

## What is read once for a page of messages?
- `ws_message_files_read($rows, $viewer)` (`messages.php`) hands `ws_message_payload()` a `cards` part made by `ws_canvas_cards_read()` (`canvas_card.php`), one query a kind: the pages' versions (`ws_page_versions_map()`), the drawings' versions without their documents (`ws_canvas_card_drawing_rows_map()`), the tables bound to the canvases (`ws_canvas_tables_map()`), those tables with their shares (`ws_wtables_with_shares()`, `wtables.php`).
- The names and the drawing states it reads already now hold a canvas's other part too.
- Every function of one page or one canvas is the list function with one id. `ws_page_card()` and `ws_canvas_joined_card()` read for themselves when nothing is given.

## Where is the right asked?
- `ws_canvas_tables_card()` asks `ws_wtable_given($viewer, $row, $shares, 'view')` for every table of every card, never once for the page. `ws_wtable_for()` is the same function with the row read by itself.
- What is read together is rows alone, the same whoever reads: a table's shares are those of everybody. A table missing from it is one not reached, drawn nameless, never read again nor guessed.
- Never keep a card, a name or an answer of `ws_wtable_given()` between cards: two readers may be drawn in one request.
- `tests/workspace_messages_read_together_test.php` (`…page_cards…`) draws ten cards for six readers in nine turns, a share taken away between two pages, and fails when an answer is remembered or the right is not asked.

## What still costs a query a card?
- A joined canvas whose message carries the drawing: whether that file is still the drawing needs its newest document, read one at a time as one may be megabytes. It was read twice.
- The time left is the database looking through the drawings' documents for a few words (`ws_canvas_card_states()`, the makers' handles): no index helps.

Figures: `channel-opening-cost.md`. Related: `canvas-card.md`, `canvas-tables.md`, `channel-messages-read-together.md`.
