---
name: agent-wake-waits
description: The agents' hourly brake (agent_wait.php, #19550): a person always wakes an agent and takes no room of the hour; an agent's message past it waits and is handed over in one request
---

## Whom does the hour count, whom does it hold back?
- It counts the wakes no person caused (`ws_agent_hour_count()`) against the agent's own limit, 30 an hour until another is typed ([[agent-hourly-limit]]): an application's message, an agent's answer, a message through an OAuth connection, a scheduled wake, whatever a flow or a scheduled action writes (`ws_event_depth()` above 0), an application's run on a task.
- A person's message, their answer to an agent's question, Ask again on the Agents card and a run they start on a task are never held back and not counted (`ws_agent_wake_by_person()`). A tag in a note, cell or task counts by who saved it, not by who wrote the card it hangs on.
- The mark: `ws_ai_requests.mcp_task_note` = `person` (only an MCP server's own requests write that column otherwise); a row without it is counted.
- Before #19550 a wake past the hour's limit was refused whoever wrote, and an agent's message was lost.

## What happens past the brake?
- An application's message waits (`ws_agent_wait_add()`): a row of its own with agent `await:<id>` (app agent) or `mwait:<id>` (model), status queued, `note_text` `waits`. No picker, claim, push door or count reads that value, so no schema change. The channel's line says it waits, once an hour; the line under the message too.
- A flow's Ask an agent box does not wait: it needs its own request and is refused at once, as before. A flow's other messages wait. The owner's name on them does not make them a person's: a flow and an agent would wake each other for ever. A person's message sent later is theirs.
- A scheduled wake and an application's run on a task are refused as before: the next due time makes a wake; the caller is told.
- The depth brake refuses as before; nothing waits for it.

## When are the waiting messages given?
- `ws_agent_waiting_turn()`: on every tick of the general job, by screens carrying the queue on (`ws_model_kick()`), when the agent reads its open list, and with the next application's message in the channel once the hour has room (that message joins them).
- One request a channel (a request is answered in one channel), the channel that waited longest first, at most 50 messages; it hangs on the newest. `note_text` holds `{"waited":[{"m":id}]}`; the waiting rows are deleted.
- The brief gives the messages in order with their writers (a `request` block each) and says to close with no_answer when all were dealt with meanwhile. The API's `message.text` holds them all. A model agent: `ws_agent_waited_start()`.
- A person's message meanwhile makes its own request at once and carries none of them: they are another writer's words and keep their turn.
- Two runs at once: a conditional UPDATE takes the rows for one of them; a take that never finished is free again after 5 minutes.

- The same turn first finishes the wakes of an answer whose process ended before them: [[agent-answer-with-close]].

## What if a message changes?
- Edited: the words are read when the brief is; one whose edit box is open stays for a later turn. A tag taken out leaves the wait, as it leaves a request.
- Deleted, its conversation cleared, the agent deleted or no longer allowed there, the channel archived: dropped with the reason (`ws_agent_wait_drop_reason()`). A paused agent's messages wait a day.
- The newest one deleted after the hand-over: the request moves to the one before (`ws_agent_waited_row()`).

## Where is it seen?
- The Agents card's activity: "Messages waiting for the hour to have room: N". Tests: `tests/workspace_agent_wait_test.php`.
