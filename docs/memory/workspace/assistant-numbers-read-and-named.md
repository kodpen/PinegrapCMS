---
name: assistant-numbers-read-and-named
description: Pinegrap AI and numbers a person sees: an order's number never inside a tag (#22241, #23026), a task searched for by G-17 or a list of such numbers (#22242), a number not found named as such
---

## Why did an answer read "Deleted record" for right orders?
- A card of rows names an order by its number alone, and the assistant's rules ask for tags, so in 2 of 10 tries it wrote `<#order:1731>`. A tag holds the database id: the reader saw "Deleted record", or another customer's order where that id exists (issue #22241).
- `ws_bulk_work_told()` now says once, under `numbers`, that these are order numbers and are written as they stand. It is a sentence of its own and not a tag beside each number: 20 names a step at 16 characters each cost more, and ids stay out of what is told (`assistant-bulk-card-told.md`).
- Claude and the applications get it too (`many.numbers`), and so do a later turn and `read_card` (the end of the first line).

## Which other kinds are named by a number that is not their id?
- Only the order: on a card of rows, and in the warning of a booking's cancel, where `card_warns` gives the tag beside the number (`workspace-change-card-warning-told.md`). A task's number is its id; a plan item, an account and a booking are named by words; an invoice's number has letters, which no tag takes.
- The other searches and reads give the tag beside the number (`assistant-record-numbers.md`).

## What is put right in an answer that still has such a tag?
- See `assistant-number-in-tag-put-right.md`.

## How is a task searched for by its number?
- `includes/workspace/task_numbers.php`: `ws_task_number_asked()` reads `G-17` in every panel language's letter; `ws_task_numbers_asked()` reads one or a list (`G-10, G-13 and G-17`, `#10, #13`, `10, 13`).
- The tool's text says that several tasks are one query.
- Read by `search_records` with and without filters, the # list, Ctrl+K and My Tasks. Before #22242 the filtered search read `17` and `#17` only and said existing tasks were not there.
- The tasks of those numbers come first; a title that holds the same words is shown after them. `17` and `#17` alone stay the number only.

## What does the search say of a number it does not list?
- `not_found`: no such task, or one the asker may not see; the two read the same.
- `outside_filters`: the task is there and the asker may see it, but the filters leave it out; with its status and due date.
- `not_looked_for`: numbers after the first 20 of one search.

## Which searches read no list of numbers?
- Orders: `#1731` alone is read; several are searched for one at a time. Calendar events and plan items show no number.

## Where is it tested?
- `tests/workspace_ai_task_numbers_test.php`, `tests/workspace_bulk_work_told_test.php`.

Related: docs/memory/workspace/assistant-number-in-tag-put-right.md, docs/memory/workspace/assistant-bulk-card-told.md, docs/memory/workspace/workspace-search-words.md, docs/memory/workspace/assistant-record-numbers.md
