---
name: assistant-change-kinds-on-demand
description: propose_change names each kind by its key, an area a line, and tells its actions, fields and rules when a request is about it; the rules-first answer, the step's ceiling, how a new kind joins
---

## Why does propose_change not hold every kind's fields?
- Every step sends the tools again. With all 50 kinds told, a step read 50,000 to 70,000 tokens; cached input counts in full against the day's share (#21873).
- Only the kinds a request is about have their actions, fields and rules in the tool. Every other kind is its key alone, on its area's line, with a word or two in brackets where the key does not say what it is: `includes/workspace/ai_change_kinds.php`, `ws_ai_change_areas()`.
- A line for each kind left 22 of the 20,000 a step may take; the ceiling is a site's allowance and is not raised.

## Which kinds does a request start with?
- `ws_ai_change_kinds_start()`, once, into the state's `change_kinds`: the records its line tags, the record its screen shows, a task's own two kinds on a task, the kinds its words name, else those of the earlier line it goes on with. At most 8,300 characters.
- Words are matched as word beginnings against the kind's label, its key and `ws_ai_change_kinds_words()`. A product named for its stock starts with the kind stock alone. The words that must not match, and the fields told later: `assistant-everyday-words.md`.

## What of any other kind?
- The first propose_change, chain or propose_bulk_change call that names it is answered with its label, its actions and rules (`rules`, `note`) and makes no card, even when the call would fit: "price 50" fits and means 0.50. It is no failed try.
- An action the kind does not have is answered the same way at the first call; a kind already told answers with its actions alone.
- With no turn left to call again the call is checked as it is; one that sets an amount of money is refused with what to say.
- A kind the person may not change is in no line and gets no rules.
- A product's bulk rules (pictures, many new ones, variant sets) come with the first bulk call.

## A new product in a talk lacks its content, barcode or HS code?
- `product_new` and `record_new` are a flow's job's alone; in a talk they took the room of `product` and `form` (#23078). `ws_ai_change_kinds_job()` names the person's kind for each: no talk lists a job's kind, its words start the person's, and a call naming it outside a job is read so (`ws_ai_change_kind_mapped()`). Its waiting cards still apply.

## How does a new kind join?
- Its row in `ws_change_types()` is enough: line and rules are made from it by `ws_ai_changes_guide()`, the one source. `'area'` beside the label is a key of `ws_ai_change_areas()` (a test fails without one); `'hint'` is the word for a key that does not say it; `'words' => array(…)` adds everyday names. A job's kind with a person's twin joins `ws_ai_change_kinds_job()`.

## What does a key without a hint cost?
- `note_word` was proposed 4 of 4 times with its line, 0 of 4 by its key alone: a tool that looks close wins (2026-12-27).

## Who still reads every kind whole?
- The Site API, MCP, Claude, a flow's job and an application agent; area and hint are not in their text. A state without `change_kinds` gets the whole guide and no rules-first answer.

## How big is a step?
- `tests/workspace_ai_step_size_test.php` holds a step with the change group at 20,000 characters above one without, and on a site with every kind (`tests/helpers/change_kinds_all.php guides`) at 13,000 while no rules are told, the guide in propose_change at 5,000 of it.
- One more kind costs its key, about 15 characters, 30 with a hint. Its rules (40 to 9,900 characters) count only in a request that starts with it, inside the 8,300.
- Kinds of one score keep the list's order; PHP 7 shuffled them.
- Measured on 106 kinds: 20,765 for a made-up request naming every kind (2026-12-28). Its 20,800 is a watch figure: the PR that crosses it raises it to the next hundred, never above 21,300; no hint is cut.
