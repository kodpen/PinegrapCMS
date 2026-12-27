---
name: assistant-change-kinds-on-demand
description: propose_change names each kind of change in one line and gives a kind's fields only when a request is about it; the first call answered with rules, the step's ceiling, how a new kind joins
---

## Why does propose_change not hold every kind's fields?
- Every step sends the tools again. With all 50 kinds told, propose_change was 81,816 characters on dev and a step with it read 50,000 to 70,000 tokens; cached input counts in full against the day's share (#21873).
- Now each kind has one line (key, actions, label) and only the kinds a request is about have their fields and rules in the tool: `includes/workspace/ai_change_kinds.php`.

## Which kinds does a request start with?
- `ws_ai_change_kinds_start()`, once, into the state's `change_kinds`: the records its line tags, the record its screen shows, a task's own two kinds on a task, the kinds its words name, else those of the earlier line it goes on with. Together at most 8,300 characters.
- Words are matched as word beginnings against the kind's label, its key and `ws_ai_change_kinds_words()`. A product named for its stock starts with the kind stock alone.

## What of any other kind?
- The first propose_change, chain or propose_bulk_change call that names it is answered with its rules under `rules` and makes no card, even when the call would fit: "price 50" fits and means 0.50. It is no failed try, and an answer of the same turn waits for it.
- With no turn left to call again the call is checked as it is; one that sets an amount of money is refused with what to say.
- A kind the person may not change is in no line and gets no rules.
- A product's bulk rules (pictures, many new ones, variant sets) come with the first bulk call.

## How does a new kind join?
- Its row in `ws_change_types()` is enough: line and rules are made from it by `ws_ai_changes_guide()`, the one source. `'words' => array(…)` in the row adds everyday names.

## Who still reads every kind whole?
- The Site API, MCP, Claude, a flow's job and an application agent. A state without `change_kinds` gets the whole guide and no rules-first answer.

## How big is a step?
- `tests/workspace_ai_step_size_test.php` holds a step with the change group at 20,000 characters above one without.
