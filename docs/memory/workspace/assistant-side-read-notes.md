---
name: assistant-side-read-notes
description: How a side read's notes reach the answer: the conversation begins again after each part, yes or no on each note, the site counts, the reader's remarks on its own reading stay behind
---

## What does the reader see after its notes?
- The conversation begins again (`ws_side_read_begun()`): the question, what the site has kept (lists gone through, count, notes), then the next rows or the end of the list. No `note_found` call stands there without its rows. Records read one by one are put away the same way.
- Two texts that asked the reader to trust its notes did not help: it saw its calls without rows, took them for made up and wrote so, and in 4 of 6 tries the assistant dropped right notes (#21921, #22284). Add no third.

## Who counts "how many"?
- The site (`ws_side_read_counted()`): each note carries `yes` (one of those the question asks for) or no. The number of notes is not the number asked for: 101 notes were told as 101 products, 8 of them being the opposite.
- `rest` of `note_found` says what every row not noted is, in words: `in_the_answer` or `not_in_the_answer`. As true or false it was given the wrong way round in 2 of 6 questions over 125 products, 50 rows marked yes while the remark said that none is (#22413). For "which never mention it" the reader notes the few exceptions, and the site counts the others.
- A `rest` of `in_the_answer` that would mark more than half of the rows on the table, with no note saying no, is asked about before it is written (`ws_side_read_rest_doubted()`): the reader gets up to three of those rows, not the whole table, and gives `rest` once more. Confirmed, it is not asked again in that side read; taken back, the next such part is asked about too.
- Without an answer to that the rows stay unmarked. It takes one call, so it is left out with fewer than 3 left (#22622: 122 of 136 products marked as the answer, where 4 were).
- When a confirmed `rest` is still not counted: `assistant-side-read-judged-by.md` (#22741).
- A `rest` that a model wrote at the end of `remarks`, behind a closing tag of its own, counts (`ws_side_read_remark()`); the markup is taken off. In the middle of the remarks it is a quotation and says nothing.
- A row marked by `rest` reads "looked at, no", and their number is told: a bare "no" was taken for a row never read.
- Rows looked at and not noted are counted and named to the request, 1,500 characters at most: without that "87 were never read" was told of rows that had been.
- A later pass's yes or no replaces the earlier one (cut text: `assistant-side-read-second-pass.md`); the note stands behind the earlier note.

## And a record opened whole after its row was noted?
- The next call has `note_found` alone, and the new note takes the place of the earlier one ("to be read whole"); then the conversation begins again without the full texts. No record of a list is opened when fewer than two calls are left, one to note it and one to sum up.

## How is a record named in the list?
- An order, invoice, quote, waybill or receipt by its tag and its number, `- <#order:1055> number 1750, yes: …` (`ws_side_read_row_named()`). As `1055 (1750)` the number was put into the tag: 26 of 26 orders read "Deleted record" (#22412). A record with a name stays `41 (CGB-76)`, which is shorter; where the name is digits alone it has its tag too.
- A tag with a number in it all the same: `assistant-numbers-read-and-named.md`.

## What reaches the request?
- The site's counts, then the notes, yes first, then the reader's words. It is told to answer from the list and not from what the reader says of its own reading, and to give all those with yes, none left out by a rule of its own (it had said that no district is used abroad).
- `remarks` stay with the reader once every row was looked at. Where a part is missing they go along. Findings the reader wrote as plain words instead of calling the tool (`words`) always do.

Related: docs/memory/workspace/assistant-side-read-lists.md, docs/memory/workspace/assistant-side-read-second-pass.md
