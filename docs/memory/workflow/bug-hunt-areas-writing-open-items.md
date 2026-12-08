---
name: bug-hunt-areas-writing-open-items
description: Bug hunt of the message writing rules for AIs (writing_rules.php) and a channel's open items line (open_items.php), 2026-12-08: four faults fixed, what read clean
---

## What was read?
- `includes/workspace/writing_rules.php` and `open_items.php` with their tests; read only: `render.php` (lists, tables, tags), `refs.php` (`ws_tokens_normalise()`), `interact.php` (`ws_polls_map()`, `ws_poll_vote_state()`), `agent_question.php`, `approvals.php` (`ws_approvals_map()`), `status.php` (`ws_status_cards_map()`, `ws_checkin_answer_check()`), `people.php`, `drawOpenItems()` in `workspace.js`.

## What was fixed?
- The tag line told an AI to tag "a message, a record or a person" as `<#message:ID>`; a person written `<#user:N>` is dropped from the sent text by `ws_tokens_normalise()`. The line now names `<@user:ID>` for a person; a test sends every tag the lines name through the normaliser.
- The list line said lines starting "1. " make a list; a list numbered "1. ", "1. " stays text (`ws_text_blocks()` wants 1, 2, 3). The line now names "1. ", "2. ".
- An agent question was marked "Waiting for you" for an asked reader who may not write in the channel, whose card has no vote (`can_vote` needs `ws_can_post_channel()`). `ws_open_items_poll_mine()` now asks for it on questions as on polls.
- A check-in stayed on the line for its week while only a member whose account is gone had not answered; the card's "waiting" list leaves such a member out. `ws_open_items_checkin_waiting()` counts as the card does.
- The guide's workspace topic must stay within 4,096 bytes: the list and quote lines were shortened so the two longer lines fit.

## What read clean?
- Every other example draws as said (bold, code, table, quote, link, a bare #12 and a heading as text); the short form and the pointer.
- Polls and approvals: closed, taken back, past `closes_at`, deleted, an earlier version of the conversation, hidden for the reader are left out as the cards leave them; approval `mine` follows the card's `can_decide`; guests get nothing; the screen draws every text as a text node.

## What was left?
- Nothing found outside the two files.
