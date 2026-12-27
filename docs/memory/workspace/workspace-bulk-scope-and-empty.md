---
name: workspace-bulk-scope-and-empty
description: An assistant's bulk change reaches all that match, not the ten ids of a cut search (only_these); a field emptied in bulk is written, and a run that changed nothing says so
---

## Why did "all" change only ten records? (#21966, PR #21968)
- `search_records` answers a page of ten, and the model passed its ids as `scope: ids`. Now `ws_ai_step()` keeps each page that may be cut in the request (`bulk_pages`, `ws_bulk_page_seen()`), and `ws_ai_propose_bulk()` refuses ids that are exactly such a page (`ws_bulk_page_check()`, `bulk_reach.php`).
- The refusal says how many match, counted by `ws_bulk_match()` itself, and which scope reaches them: `search`, `all`, a task's `filter`, or none.
- Meant exactly those: `only_these` true. The card then says "only 10 of the 377 that match" (`spec.of`; an application's own `of` is not taken).
- Nothing is refused where the site cannot know: another request, a pasted list, ids that are not the whole page.

## What if no scope holds the condition (a country, a date)?
- The guide and the refusal tell the model to say first that not all can be reached. No scope filters by a field's value; tasks have `filter`, and orders one of status, days and paid (`assistant-chain-many-orders.md`).

## Where does scope search look?
- In the kind's `names` columns of `ws_change_types()`; `ws_bulk_search_told()` lists them in the guide. For a contact also the company and the e-mail address, and the card's words say so.

## Can a bulk change empty a field? (#21967, PR #21968)
- Yes, with `set` or `values` and an empty value; before, the card showed "(empty)" and nothing was written. For `generate` an empty text is still skipped.
- `value` left out of a `set` is refused, for tasks and plan items too: it read as empty.
- Refused at the proposal: a field of the kind's `required` list, a contact's last name or address field (`ws_bulk_bare_refusal()`, asked again as each record is written), and what `ws_change_check()` refuses. The first 50 records are asked, of contacts all; one that allows it makes the card, the others count as "could not be changed".
- One record's own card still takes an empty product code, group name or event name: `ws_change_check()` does not ask for them.

## What does the line of an applied card add?
- "nothing was changed" or "2 could not be changed" (`ws_bulk_outcome()`), in the talk and in the channel. In the talk a card that changed nothing has no tick.

## Can it be undone?
- Only a bulk card of tasks, plan items or e-mail conversations; an emptied due date comes back. A bulk change of records has no Undo, so its emptied texts are gone.

Tests: `tests/workspace_bulk_reach_test.php`.

Related: workspace-bulk-step.md, workspace-bulk-update-rules.md, assistant-search-counts.md
