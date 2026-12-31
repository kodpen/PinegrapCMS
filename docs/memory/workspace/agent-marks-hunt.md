---
name: agent-marks-hunt
description: Bug hunt of the marks that tell an agent, an assistant or a model from a person (2026-12-31, #23855): what was fixed, read clean and left
---

## What did the hunt of the agents' marks fix?
- A task held by an agent switched off read "agent:13" (an assistant: "AI assistant") beside its right face, on the task row, the board, the drawer and the bell. `ws_assistant_name()` now asks `ws_agent_name_of_key()` (`agent_shown.php`): the name, else the `@handle`; a removed one reads "The agent" or "AI assistant", never its key. The approval card and result line use the same.
- An agent's tag in earlier messages turned into its application's plug and handle once it was switched off. Drawn tags take `ws_agent_tags_drawn($app_ids)`, one more query and only when a tag is no active agent's; the @ list and typed handles keep `ws_agent_tags()`, active ones alone.
- A model assistant switched off read "Assistant · always ready" in Channel info and "Last seen: Always ready" on its card; now Paused, with the state square, and no last seen.
- A long name on an approval card fell under its face; it wraps beside it (`.ws-approval-name`, no unit test: seen on the screen).

## What read clean?
- `pg_agent_mark_of_model()`: unknown, empty, capital, maker-prefixed names; an unknown name has no mark, a 90-character one is cut with an ellipsis and is whole in its title.
- A message's model is the one kept with its answer: changing the assistant's model changes no older line; no kept model, no text.
- A renamed agent has its new name on old lines; a picture that cannot be loaded gives way to the chip.
- Screen readers: every face is hidden or has `alt=""`, the name stands beside it, the approval row says "agent" in words.
- A channel page's queries grow with the number of different agents, not of messages: 26 rows of 11 agents 85, the same three times over 85 (measured 2026-12-31).
- The @ list, "Who has seen it", the agent card, Site Settings' list; at 1,440 and 390 px, light and dark.

## What was left?
- The lines of a removed agent are drawn as its application, round with letters: the registry row is gone (`agent-faces.md`, "Who has no hexagon?").
- Read in code, not opened: the guest page, the dashboard's digest with a writer, conversations.

Related: docs/memory/workspace/agent-faces.md, docs/memory/ui/agent-marks-files.md, docs/memory/ui/agent-marks-drawn.md
