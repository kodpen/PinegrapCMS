---
name: assistant-talk-use
description: Plan assistant-talk, step AT11 in detail: "Use by person" in Site Settings › Assistants and agents: the period, the table of figures, the switch, the largest context, who sees it
priority: 6
---

## Where is it?
- Sheet 4, board B (`assistant-talk-drawing.md`). Site Settings › Assistants and agents (`includes/settings/workspace_assistants.php`, section `pgset-ws-agents`) has three folded rows; "Use by person" is the fourth, drawn for the Administrator role only.
- Shut, it costs nothing: its figures are read by one `api.php` action (`assistant_use_by_person`, token, the same gate) when the row is opened or the period changes.

## How is it put together?
- A segment "Last 7 days", "Last 30 days", "This month", and a search field "Find a person" at its right.
- A table from Design examples' list table: Person (picture and name), Requests, Tokens, Share (a 4 px bar and a percentage of the period's tokens), Last question (how long ago), and the switch "May use assistants" (AT10's right, saved at once with the token).
- The first row is "Total". Then people by tokens, then by requests; 25 a page with "Show more". A person who left the team is listed by name while the period holds a request of theirs, with no switch.
- Two quiet lines under it: "Only figures are shown. Nobody's talk can be read here." and "Tokens are counted for Pinegrap AI and model assistants; Claude and application agents count requests only."
- Under them one field: "Largest context a person may set", a number of tokens, empty for the assistant's own ceiling; saved with the section's other settings in their row. AT3's limit reads it.
- Empty: "Nobody asked an assistant in this period."

## Where do the figures come from?
- `ws_ai_requests`, grouped by `requested_by` and bounded by `created_at`: every request a person asked, in a talk, a channel, the Studio, the canvas or on a task; tokens are `tokens_in` + `tokens_out`. One query a read; the names come from the people's briefs the Workspace already builds.
- A request an application or a flow asked without a person is not in a person's row; "Total" counts people's requests only and says so in its title's hint.
- The figures the three rows above show by assistant (`workspace/agent-activity.md`) are not changed.

## What must not be skipped?
- Owner (2026-12-14): figures only, never a talk's text ("Kişi bazlı rakam, metin yok"). The action answers numbers, names and times; no line, no question's words, no place.
- Run the query's `EXPLAIN` on a dev table of 100,000 requests and put the plan in the PR. If it needs an index the table lacks, that is a schema question: ask (Working mode 10) and ship the row without waiting, bounded to 30 days.
- The switch here and on Edit User write the same column through one function.
- `tests/assistant_use_by_person_test.php`: the gate (a Designer and a Manager refused); the period's bounds; the total; the share's rounding to 100; a left person's row; nothing but figures in the answer.
- `workspace/assistant-use-by-person.md` is written.

## Screen check?
- Light and dark at 1440 and 390 px: the row shut among the four; opened with each period; a search; a switch turned off; the empty period; the field saved. Below 768 px the table keeps Person, Requests and Tokens and folds the rest under the row.
