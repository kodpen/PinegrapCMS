---
name: assistant-numbers-read-and-named
description: Pinegrap AI and numbers a person sees: an order's number never inside a tag (#22241), a task searched for by G-17 or a list of such numbers (#22242), a number not found named as such
---

## Why did an answer read "Deleted record" for right orders?
- A card of rows names an order by its number alone, and the assistant's rules ask for tags, so in 2 of 10 tries it wrote `<#order:1731>`. A tag holds the database id: the reader saw "Deleted record", or another customer's order where that id exists (issue #22241).
- `ws_bulk_work_told()` now says once, under `numbers`, that these are order numbers and are written as they stand. It is a sentence of its own and not a tag beside each number: 20 names a step at 16 characters each cost more, and ids stay out of what is told (`assistant-bulk-card-told.md`).
- Claude and the applications get it too (`many.numbers`), and so do a later turn and `read_card` (the end of the first line).

## Which other kinds are named by a number that is not their id?
- On a card of rows only the order. A task's number is its id; a plan item and an account are named by their title.
- The other searches and reads give the tag beside the number (`assistant-record-numbers.md`).

## What is put right in an answer that still has such a tag?
- `ws_answer_order_numbers_said()` (`includes/workspace/order_number_tags.php`), before the answer is stored: a tag of an order the asker cannot open or that does not exist, whose number is the number of exactly one order of the card made with this answer, gets that order's id.
- The orders a side read of the same request looked at are taken in the same way (`ws_answer_aside_numbers_said()`, from `orders` in `$state['asides_done']`), before the answer is handed over (#22412).
- A tag that opens an order stays, as it may be the right one, but for one certain case after a side read: its own number stands right behind it, `<#order:1746> (1746)`, that number is one looked-at order's, and 1746 was given to the assistant neither as a tag (`seen`) nor as an `order_id` in its messages (`ws_answer_number_twice_said()`, #22571).
- There `(no. 1746)` and `(1746, $520.00)` count too; before the tag, without brackets or in a table cell of its own it stays. With 500 records in `seen` nothing is certain and it stays. The rest is kept out by the sentence and the side read's tags alone.
- A later answer without a card or a side read of its own is left as it is.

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
- `tests/workspace_ai_task_numbers_test.php`, `tests/workspace_order_number_tags_test.php`, `tests/workspace_bulk_work_told_test.php`.

Related: docs/memory/workspace/assistant-bulk-card-told.md, docs/memory/workspace/workspace-search-words.md, docs/memory/workspace/assistant-record-numbers.md
