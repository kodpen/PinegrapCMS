---
name: person-status
description: Start file of a person's own status (Busy, Out, Sleeping…; note, end): what binds it, who sets it, which person-status-* file holds each part
module: person_status
---

## What is it?
- A kind, an optional one-line note and an optional end a person sets for themselves, kept in `ws_profiles.status` (11.0.290). Team members see it beside the person's name and on the card; agents read it in their briefs to know whom to ask and how long to wait. Plan person-status, steps PS1 to PS4 (#12263, #12283, #12299 and the /mystatus step).
- Owner (2026-11-28): a status a person sets, which the channels' agents read and act on: whom to call, how long to wait, why no answer came (`workflow/decisions-made-schema-57.md`, column on `ws_profiles`).

## What did the architect settle? (not the owner's words)
- Kinds: Available, Busy, In a meeting, Out, Sleeping, On leave. Note: one line, 80 characters. End: 30 minutes, 1 hour, 4 hours, today, morning, a chosen time or none; each kind has its default. An ended status reads as none, with no job clearing it.
- Only the person sets it: the panel, `/mystatus`, their team devices session or their own OAuth connection; never an application's key, never a manager for somebody else.
- It informs and holds no push: quiet hours stay the only thing that does. The heartbeat dot (`ws_presence()`) stays as it was; the two never share a place.
- Team members see it wherever they see the person; a guest and the guest page never.
- In a brief the note is a person's text: one line inside a data block, under the standing caution (`workspace-outside-caution.md`). Last seen stays a channel manager's (`person-card-facts.md`).
- `ws_person_status_ready()` probes the column; before it nothing is drawn, told or written.

## Which file holds what?
- The column, the pure rule (`includes/fn/person_status.php`), the save, `GET` / `POST /workspace/status`: `person-status-rule.md`.
- The Status dialog, the account menu's row, the mark beside names, the card's and the composer's lines: `person-status-screens-ui.md`.
- The briefs' "People" block, the instructions' lines, `status` on the API person card and members, the line under an agent question: `person-status-agents.md`.
- The `/mystatus · /durumum` command: `person-status-command.md`.
- "In a call" beside the status, read from the calls (#15828): `person-in-call.md`.

## What was left out? (each a later yes of the owner)
- A status that holds notifications; a history; a status taken from the calendar; an agent's own status; kinds a site adds.
