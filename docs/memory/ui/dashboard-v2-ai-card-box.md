---
name: dashboard-v2-ai-card-box
description: The dashboard Assistant card's one writing box, "Just ask" or "Give a job": whom its picker lists, which channel a job goes to, what is said when it is sent or refused
---

## What is the box?
- One form on the Assistant card: the field, under it the switch "Just ask" / "Give a job", the assistant picker and Send; then the status line and, under "Give a job", the note naming the channel, under "Just ask" the talk's newest line (`dashboard-v2-ai-card-ask.md`).
- Built by `includes/dashboard/v2/ai_box.php`, drawn by `writingBox()` of `pg_dash_cards_assistant.js`. The card writes nothing itself and approves nothing. Before #24283 the field only asked, and a job went to Claude alone from a box drawn while Claude was connected.
- "Just ask" is chosen when the card is drawn; only agents on the site: it is off and "Give a job" is chosen.
- The English is "Just ask", not "Ask": the key "Ask" reads "İste" (ask for an approval) in the Turkish pack. The Turkish is "Sor".
- "May use assistants" off: no box, the note (`core/assistant-right.md`).

## Whom does "Give a job" list?
- `pg_dashboard_v2_ai_job_ones()`: Pinegrap AI while on, the model assistants, the active application agents, Claude always. One that cannot take a job (Claude "not connected", another "not ready") stands quiet, `aria-disabled`, and is never chosen; the keys still stop on it, so a screen reader meets it.
- The choice is kept in the browser for the person (`pg_dash_ai_job_<user id>`); one that is gone falls to the first that can take a job.
- The picker is the Assistant column's (`assistant-panel-picker.md`); its rows take `line` and `off`. A site whose only assistants are agents has no column, so the dashboard prints that script itself (`pg_dashboard_v2_assistant_script()`).

## Which channel does the job go to?
- Per assistant: the public or private channel the person last asked it in, else the oldest public one, else, for an agent or a model assistant, the oldest private one the person is a member of; only where they may post and it may be asked. A line of their own talk, a discussion, a direct message and the digest do not count as "asked in".
- "No channel" is said only when it stands in none of those (architect, 2027-01-01). Before #24324 an agent alone in the person's private channel, never asked there, read so. The name of a private channel they are not in is never read.
- Pinegrap AI and Claude go to a private channel only where the person asked them before.
- "Last asked" is looked for among the site's newest 5,000 requests (`PG_DASHBOARD_V2_AI_ASKED_SPAN`): the table has no index by the person.
- Measured (MariaDB, 2027-01-01): the card's request 90 queries before the box and 95 with it, 94 with 200 channels, 17 agents and 30,000 requests; 45 ms in each.

## How is it sent, and when is it refused?
- `ws_send` with `job_for` (`ai`, `claude`, `model:<id>`, `agent:<id>`): `ws_job_refusal()` (`includes/workspace/job_send.php`) refuses before anything is written, and the text stays in the field. Without `job_for` the Workspace writes the message and puts the reason under it, which nobody on the dashboard would see.
- Refused for: the person's switch, one that is off or lacks something, a channel that does not let it in, the person's limit of waiting requests; no right to post and an archived channel by `ws_send` itself.
- The server puts the tag before the words, so a job starting with "/" runs no command. The tag counts in the 4,000 characters: a text of exactly 4,000 is refused.
- Sent: "Sent to #{channel}. {name} answers there." and "Open it". Where the Workspace first asks whether the assistant may remember the person's history (`workspace/assistant-talk-channel-consent.md`), the line says it starts once they choose there.
- A lost answer: sent again under the same `send_key` (`workspace/assistant-line-sent-once.md`).

Tests: `tests/dashboard_v2_ai_test.php`. Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/ui/dashboard-v2-ai-card-ask.md, docs/memory/ui/dashboard-v2-ai-card-states.md
