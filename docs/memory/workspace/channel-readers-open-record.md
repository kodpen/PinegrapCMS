---
name: channel-readers-open-record
description: Whether every reader of a channel could open the record a change is on, before a decision names it and gives values: the one function that asks, the list each kind of change stands in
---

## What is the rule?
- What a channel is told about a change never holds more than each of its readers could open on the record itself (architect, 2026-12-25; PR #20663).

## Which function answers?
- `ws_change_readers_open($type, $record, $channel, $change)` (`includes/workspace/change_open.php`), asked through `ws_change_decision_named()`, which adds the person's own talk. A card asks the same of its one reader (`workspace-change-readers.md`). `$change` carries `action`, `id` (a new record's), `values` and, for many records, `ids`.
- Yes: the record by its name, with its values, what `ws_change_decision_says()` holds back apart. No: its kind and number and, for a change, which fields changed; "goes on being sold in" is left out too. What else the writer has to say (a stock notice) is in no decision ([[workspace-change-said-by-right]]). Without a channel the answer is no.
- Between the two: a product on sale and an event on a public calendar tell what every visitor reads (`workspace-change-public-side.md`).

## Which list does a kind stand in?
- `ws_change_decision_kinds()`; a kind in none fails `test_workspace_change_names_every_kind_is_decided`.
- `named`: a site setting, every visitor reads it.
- `site`: a page and what belongs to it, a file, a comment, a translation of a page. Told where every visitor opens the record, before and after the change; published or approved by it, after; deleted by it, before.
- `team`: a plan item, a person's own status. Any channel without a guest.
- `open`: kinds of the shop, the ERP, contacts, calendars, forms, users and the design. Told where every reader holds the kind's right and, for the user role, reaches that record.
- `shared`: a task and what is on it, a channel's settings, its board. In its own channel and, while that one is open to the team, in any other; never where a guest reads along. A task without a channel: nowhere.
- `place`: a channel's memory, note, Word file and file, a message, an e-mail conversation, an approval. In its own channel alone, and not where a guest reads along.
- `own`: a note, a table row, a flow, a copy of a note, quiet hours, a person's plan. In the person's own talk alone.

## Who are a channel's readers?
- `ws_change_channel_people()`: the whole team for an open channel, else its members. A guest's room and a channel with a share that has not ended have a reader outside the team (`ws_change_channel_outsider()`): they are told what is on the site alone. A guest opens the conversation, not the channel's notes, memory, files or board, so these go unnamed there too (architect, 2026-12-25).
- A discussion's decision is copied into its channel, so the channel's readers are asked (`ws_change_told_channel()`).

## What is told by its kind alone?
- A memory, a note, a Word file and a file of a channel, outside that channel: no number either (`ws_change_decision_kinds_alone()`); the lists of decisions give no id there.

## Which fields never give their value, though the record is on the site?
- Those no visitor reads there: `ws_change_decision_off_site()` (search keywords, folder, page style, publishing times, review date, a file's description). A record's translated texts are its answers.

## How many queries does it take?
- The readers one, the place one or two, however many records: `ws_bulk_finish()` asks once with `ids`. Many records of one kind are asked together (`ws_change_opened()`), of folders, calendars, contact groups and campaigns alike.

## Where is it tested?
- `tests/workspace_change_open_test.php`, over SQLite tables.

Related: workspace-change-names.md, workspace-channel-told-changes.md, workspace-change-readers.md
