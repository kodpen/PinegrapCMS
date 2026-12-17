---
name: person-in-call
description: Showing In a call to colleagues: in_call on the person brief read from live calls, the marks beside a name, the card, the direct message head and row, the API, the agents' People line
module: person_status
---

## What is it?
- A colleague live in a Workspace call shows "In a call" wherever their own status shows. Owner (2026-12-16): one of the eleven call comforts (`workflow/decisions-made-workspace-75.md`, `calls-comforts.md`), built by #15828.
- Read from the calls' members, never stored, no column; it never changes the status the person set (`person-status.md`). Only whether: never whom with, nor in which channel.

## Where is it read?
- `ws_person_brief()` carries `in_call` (bool) from `ws_people_in_call()` (`includes/workspace/people.php`): one query a request of the live calls' people (`ws_calls.state` live, `ws_call_members.left_at` 0, a person, never a guest), sifted by the pure `pg_person_in_call_ids()` (`includes/fn/person_status.php`).
- Asked only while the calls' stamp says a call is live (`ws_calls_live_somewhere()`, `calls-signalling.md`): a site where nobody is in a call pays one file check.
- Every place that hands a brief around has it: the channel's members, the person card (`ws_person_card()`), the direct message's person and the list's `directs` rows.
- The guest page copies named fields of a brief and never this one.

## Where is it shown?
- Beside a name (`personStatusMark()` in `workspace.js`): a teal `bi-telephone-fill` mark "In a call" before the status's own mark; it returns a fragment of both marks. A member in Channel info, a discussion's people, a message's sender, a row of the @ list.
- The card's line under the title (`personStatusCardLine()`): "In a call" first, then the status.
- A direct message's head: "In a call · Online" (or the last seen) under the name (pure `directSeenWords()`), the status's mark after it; the name stays the cut part, and on a phone the line under it ends in an ellipsis (`.ws-direct-seen`; before, it was cut mid-word).
- The open head follows the sync (#15881): when the list's key changes, `refreshDirectHead()` rewrites only the line under the name from the talk's `BOOT.directs` row (pure `directHeadPerson()`: in_call, presence, status; the last seen stays as drawn). The lines and a half-typed reply are left alone. Before, the head kept "In a call" after the person left until the talk was opened again.
- A direct message's row in the list (`workspace_side.js`): the mark after the name. The sync's key for redrawing the list counts `BOOT.directs`, so the mark comes and goes within 4 s.
- Never told of the reader themselves (pure `personInCallShown()`). Shown before the status column too: it needs no column.

## Who else is told?
- The API: `in_call` (boolean) on the person card (`GET /workspace/channels/{id}/members/{user_id}`) and on every `WorkspaceChannelMember`.
- The agents' "People" block: "in a call now" before the status (`ws_brief_people_lines()`).

Tests: `tests/person_in_call_test.php`. Related: docs/memory/workspace/person-status.md, docs/memory/workspace/calls-signalling.md
