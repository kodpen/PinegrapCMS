---
name: workspace-one-table
description: Plan (owner 2026-12-04): a table is added to a channel from one place, Insert's "Table" window; a channel's Data table gets a card in the conversation; the paperclip holds files only; steps OT1-OT4
---

## What is asked?
- Owner (2026-12-04, `workflow/decisions-made-workspace-56.md`): adding a table under the paperclip is not sensible; the table shared in a channel and that one have one structure and come from one place; who wants a file picks it apart.
- Today three things carry one name. The paperclip's "New spreadsheet" (Turkish "Yeni tablo") posts an empty .xlsx (`platform/office-new-files.md`). Insert's "Table" puts a plain table into the message. A Data table may belong to a channel (`workspace/workflow-table-channel.md`) but has no card in the conversation.
- The direction it follows: the own types are the centre, Office files the way in and out (`platform/office-direction.md`).

## What binds every step?
- The drawing decides, every numbered line: `workspace/channel-table-card-drawing.md` (T1 to T3).
- A channel table is a Data table made with `channel_id`, through `ws_wtable_create_check()` and the store's functions: its rights, limits, bin, API and webhooks are the ones it has today. No second kind of table.
- The card shows only what its reader may read: built for the viewer through `ws_wtable_access()`, one grouped read for all cards of a page of messages, as `ws_note_cards_map()` does for notes.
- Schema: one column, approved (message 363), added by OT1's migration step with `install_add_column()`. A step that needs more stops and asks.
- A message table and an Excel file posted before keep working unchanged. The File Manager's New menu is not touched.
- Every new sentence through `lang()` with its Turkish (`tools/tr_add.php`); the JavaScript in the workspace bundle's sources, never the built bundle. Each screen step opens its screen at 1440 and 390 px, light and dark.

## Which steps?
- `workspace-one-table-steps.md`: OT1 (the card's store and read, `free`), OT2 (the card), OT3 (the "Add a table" window), OT4 (the paperclip, close-out), one after the other.

## Who builds it?
- One PR a step. The holder, the architect, marks lines `free`.

## What is left out?
- A card for a person's own table shared with a channel; several cards of one table; rows edited inside the card; a message table turned into a channel table.

Related: docs/memory/plans/workspace-one-table-steps.md, docs/memory/workspace/channel-table-card-drawing.md, docs/memory/workflow/decisions-made-workspace-56.md, docs/memory/plans/workspace-document-note.md
