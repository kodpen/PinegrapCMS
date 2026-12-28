---
name: agent-hourly-limit
description: How often one agent may be woken in an hour is set per agent (ws_agents.hourly_max, 1 to 999, 30 by default) in its form of Site Settings > Workspace > Assistants; the one reader, the refusal (#21106)
---

## Where is the limit set?
- "Wakes in an hour at most" under Advanced in the agent's form (the Agents card), by an administrator, beside its schedule and its monthly token limit. Claude's routine has no such field: it goes by no hourly count.
- `ws_agents.hourly_max` SMALLINT UNSIGNED, default 30: in the table's creating step, in `baseline.sql` and in a catch-up step (`upgrade_2026_11_0_ws_agent_hourly_max()`). Before, 30 held for every agent; the constant `WS_AGENT_HOURLY_MAX` is now the default alone, `WS_AGENT_HOURLY_MOST` (999) the most that may be typed.

## Who reads it?
- `ws_agent_hourly_max($agent)` alone (`agents.php`): a raw row or `ws_agent_shape()`. Every place that counts the hour hands it to `ws_agent_brake()` in the same line; a test reads all Workspace files for that. It costs no query of its own: each caller has the agent's row, a run on a task through `ws_assistant_agent_row()`. What the hour counts did not change: [[agent-wake-waits]].
- A site whose files are newer than its schema: the rows are read with `*`, so the reader finds no column and answers 30; the form does not draw the field and the save does not write it.

## What is refused?
- `ws_agent_save_check()` refuses anything but a whole number from 1 to 999, an emptied field too, and names the field. The typed value stays and Advanced opens on it.
- A form that did not carry the field (Application Access, a dialog opened before the upgrade) posts null: the stored limit stays, a new agent gets 30.
- The field takes more than three digits on purpose: with `maxlength="3"` a typed 1000 was cut to 100 and saved.
- No Site API route or connector tool writes an agent's settings; `/wake` writes the schedule alone.

## Where is it seen?
- The agent's drawer, under Requests: "Woken in the last hour: 3 (30 at most)" (`ws_agent_hour_text()`).
- Tests: `tests/workspace_agent_hourly_limit_test.php`.

Related: docs/memory/workspace/agent-wake-waits.md, docs/memory/workspace/agent-registry.md
