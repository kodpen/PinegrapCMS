---
name: assistant-talk-cards-hunt
description: Bug hunt of what stands under an assistant answer (work list, proposal cards, Apply all, link buttons): what was read, what was fixed, what holds
module: assistant_panel
---

## What was read?
- `includes/workspace/assistant_talk_cards.php` whole, `assets/js/pg_assistant_cards.js` (card, cardList, links, steps), the panel's action `pg_assistant_talk_decide()` and `decide` / `decideAll` in `assets/js/pg_assistant_talk.js`.

## What was fixed?
- "Apply all (n)" counted and applied a site settings card (`alone`), which the settings plan applies only by itself. Now `ws_talk_bulk_takes()` keeps it out of the count and out of `ws_talk_decide_all()`; "Dismiss all" leaves it too.
- After "Apply all" or "Dismiss all" the answer's design proposal cards disappeared until the talk was reopened: the answer's cards were replaced by `ws_talk_answer_cards()` alone. `ws_talk_decide_all()` now adds `ws_talk_answer_design_cards()`.

## What was checked and holds?
- Who decides: `assistant_talk_decide` carries the token (`includes/panel/actions.php`), the talk is the person's own (`ws_talk_find()`), a change of another channel and an answer of another channel are refused; Apply runs the Workspace's own action with the person's rights, so a hidden button is also refused on the server.
- Twice: the buttons go off while a decision runs; a decided change is not pending, so a second Apply is refused by the Workspace action.
- Work list: request id 0 or less has no file; a broken file reads as empty; writes are under `flock`; past 40 rows the oldest go; an unknown tool reads "Used a tool"; rows are drawn as text. Only a report key is kept from the args, and only on a successful read.
- Links: report screens only for reports read with the person's rights, the page report's days and page are checked; record buttons only for tags the reader resolves; never an address from the answer's words.

## What is left?
- A card still waiting after "Apply all" (or a single decision) loses its leave line "This cannot be undone, so it is asked." until the talk is reopened: `asks` is set only in `ws_talk_extras()`.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel-cards-all.md
