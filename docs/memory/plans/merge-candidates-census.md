---
name: merge-candidates-census
description: Plan (owner 2026-12-22): six censuses of features built twice in different areas (two searches, the log screens, submissions and Data tables, two calendars, the person card, tasks); MC1-MC6, memory only
priority: 6
---

## What is asked?
- Owner (2026-12-22, in the architect's session): beside the visual and functional work, "birden fazla alana dağılmış özellikleri birleştirme yollarına da odaklanabiliriz"; of the six candidates the architect named: "Altısını da yaz".
- Each candidate is first counted, not merged: a census reads both sides and writes what a merge would be. The architect writes the merging steps from the census; a merge that changes what a person sees or may do goes to the owner first.

## What does a census write?
- One memory file, named on its step; a second one when 4 KB is not enough. No product file changes; the PR lands alone.
- For each side: where a person enters it, what it finds or shows, its parts (filters, period, sort, export, row actions, empty and failed states), who may use it, the files and functions that build it.
- What is the same and built twice, in code and in look; what differs for a reason, with the reason; what differs for none.
- A proposal: the part to share (one function, one component of the look), which side's way wins and why, what stays apart, a size guess for each piece (small, one step, several), and what would need the owner's word.
- Read in code and memory; a sandbox is opened only where the code does not say what a screen shows. Faults met are opened as `bug` issues, not fixed.

## Which steps are there?
- The six touch no shared file and are given side by side.
- MC1 (S) The two searches under Ctrl+K: the panel search box (`ui/command-palette.md`) and the Workspace search box (`palette.php`, `workspace/workspace-search-hunt.md`). Writes `ui/search-boxes-merge-census.md`.
- MC2 (S) The log screens: Site Log, Performance Log, Firewall Log, the mail queue and Automatic sends, flow runs; their filter, period and list parts. Writes `ui/log-screens-merge-census.md`.
- MC3 (S) A site form's submissions (`ui/submitted-form-overview.md`) and the Workspace's Data tables (`workspace_wtables.php`): the list, the record, import and export, who may read. Writes `workspace/submissions-data-tables-merge-census.md`.
- MC4 (S) The site's calendars and events (`calendars.php`) and the Workspace's Work Calendar and My calendar: an event's fields, repeats, rooms and bookings, the views. Writes `workspace/calendars-merge-census.md`.
- MC5 (S) One person, four records: a contact, a user, an ERP account, a Workspace guest. Where each is shown as a card or a drawer, which fields repeat, how one finds the others today. Writes `core/person-records-merge-census.md`.
- MC6 (S) Tasks: the My Tasks screen and its Board, a channel's task cards and Board, the task page; what each can do that the others cannot. Writes `workspace/tasks-merge-census.md`.

## Close-out
- By the architect: after each census its merging steps are written into a plan of their own, or the candidate is closed in a line here with the reason. This file is deleted when all six are answered.

Related: docs/memory/workflow/coordinator-worker-steps.md
