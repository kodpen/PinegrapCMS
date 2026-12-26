---
name: decisions-made-product-375
description: Decisions made, product part 375 (2026-12-25, architect), rules only: what a channel is told of a record its readers cannot open, moving a task between channels, a sample page's author line
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-374.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## What does a channel's decision line tell a reader who lacks the right to the record? (architect, 2026-12-25)
- What a visitor reads of that record on the site: for a product on sale its name and price. A kind with no public face goes by the right alone: its kind, its number and which fields changed (`workspace/workspace-change-names.md`).
- A guest's channel is told whole only what the guest can open. Notes, memory and the board go by their kind alone.
- A record's card in a channel follows the same function; the cards came in one change after the decision lines.
- A calendar event's card asks the reader's own calendars.

## Who may move a task to another channel? (architect, 2026-12-25)
- Nobody who cannot read the task's present channel: `ws_task_validate()` refuses it at every door.
- An assignee in a private channel may move the task to a wider one; the drawer says who will see it then.
- Taking somebody out of a private channel names their open tasks there.
- A repeat set on a task with no date asks as every other hand-over does.

## Does a form field of kind slug follow the office-only address rule? (architect, 2026-12-25)
- It stays exempt: a slug is made to be the address's name (`decisions-made-product-369.md`).

## What does a sample page of the classic starter say of its author? (architect, 2026-12-25, #20589)
- New sites: no "Written by" with the sign-in name. Where the view can print the author's own name it prints that; the samples are then given to the administrator.
- A test like `designer_submitter_name_test` holds it.

## Do a product's custom fields print for the buyer? (architect, 2026-12-25)
- Each of the four fields has a tick "Print on the packing slip and the order", on for running sites; a new install starts with field 1's tick off (its seeded label is "Inventory Location") and the other three on; the four ticks share one `config_text` row.
- A sentence at the setting and under the fields on the product form names both papers. One function answers "is this field printed for the buyer" for every paper a buyer gets.

Related: docs/memory/workspace/workspace-change-names.md, docs/memory/designer/submitted-form-system-fields.md
