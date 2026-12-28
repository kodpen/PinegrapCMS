---
name: assistant-side-read-lists
description: How an assistant's side read goes through a long list so that every record is seen once a pass: chosen fields, rows handed out by the site, notes kept outside the model's memory
---

## How does it read a long list?
- The site goes through it, the reader never follows a cursor (`ai_side_read_list.php`). `read_site` and `read_module` have an argument `fields` for the reader: without it, or with an unknown name, it is told the list's real columns (how often filled, how long) and where the others are (`assistant-side-read-record-fields.md`). A list of 12,000 characters or less comes at once. With `fields`, rows come with those fields alone, texts without markup and cut at 400 characters with the length said.
- How many rows had a text cut is told at the list's end, with their ids, and to the request, which says so; one read whole by its id afterwards no longer counts (`ws_side_read_uncut()`).
- Products, product groups, orders and pages have the fields of `read_record` as columns too (a product's `full_description`, an order's `lines`), read through that tool, so with its rights.
- At most 75 rows or 60,000 characters lie on the table. `note_found` (the reader's own tool, writes nothing) takes what was found as id and note; its answer is the next rows, and the last ones are put away. So each row is sent to the model once a pass; a second pass is for fields not read yet (`assistant-side-read-second-pass.md`).
- Notes are in `$state['aside']['found']`, outside the conversation; a note for an id that was not read is refused. A reader that answers in words instead has them kept as a remark.
- The next rows are handed out only while 2 calls are left, one to note them and one to sum up; what is behind them is told as not looked at.
- The page comes whole to the reader (`whole_rows`, set by `ws_side_read_reader()` alone) and the first one is counted (`include_count`); the request's own reads and the Site API answer as before.
- The reads of one turn take 45 seconds at most; the rest comes with the next rows.

## And records read one by one?
- Over 110,000 characters the reader writes its notes with `note_found`, and the conversation begins again (`assistant-side-read-notes.md`).

## Why are the cut texts not read whole by the site?
- Measured on 2026-12-27, 125 products of which 30 have a text of 1,200 characters (scripted model, characters sent divided by 3.3): the sentence costs 38,300 tokens for the whole side read against 38,200 without it, opening the 30 one by one 85,000.

## And a row only the cut part decides?
- While cut rows lie on the table `note_found` has `open`: the ids are marked neither yes nor no, also by `rest`. After the last rows the site shows them again with their texts whole (`ws_side_read_hand_whole()`), 30 rows a list and 12,000 characters a text at most, and their new notes take the place of the earlier ones (#22479).
- Shown only while 2 calls are left. Those not shown, or not readable by their id, stay in the list's `unread`: counted and named to the request as "not judged", never as a no. One the reader opens by its id later leaves it.
- Before, the reader had no `read_record` while it took notes, was not told how to open a row, and guessed from the first words.
- Scripted model with short tool texts, characters sent divided by 3.3, 125 products of which 30 have 1,200 characters (2026-12-28): none open 13,500 tokens, 5 open 17,600, 30 open 26,900, the 30 by `read_record` in one turn 32,800.

## Why was it changed?
- #21774 (PR #21787): 123 products filled the room with fields the question did not need, the reader's own notes lost the first 80, and the request opened a second side read of the same ones.

Related: docs/memory/workspace/assistant-side-read.md, docs/memory/workspace/workspace-ai-read-site.md
