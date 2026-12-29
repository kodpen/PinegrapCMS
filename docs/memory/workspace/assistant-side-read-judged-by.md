---
name: assistant-side-read-judged-by
description: read_aside takes the one yes-or-no question a record is judged by apart from the rest of the question (judged_by), and what the site does with a rest that contradicts the reader's own yes notes
---

## Why is there a second field beside the question?
- The assistant wrote "list ALL products, open each, give the number read and those that speak of a guarantee". Of such a question every record is "one of those the question asks for": the reader gave `rest: in_the_answer`, the site told "69 of 137 are yes", five were, and the answer doubted itself (#22741).
- `judged_by` of `read_aside` is that one question alone ("Does its description speak of a guarantee?"). It is optional: a sum or a summary judges nothing. `ws_side_read_asked()` gives it to the reader after the question, as data of its own, and it stands there after each part.

## Why is asking back about the rest not enough?
- `ws_side_read_rest_doubted()` shows a few rows and asks again; a reader whose question fits every row confirms it. So the question back also says how many it noted with yes itself.

## When is a rest not counted?
- `rest: in_the_answer`, the reader has yes notes of its own in this pass (`ws_side_read_own_yes()`), none with a no, and the rest would mark more than half of the rows on the table (`ws_side_read_rest_most()`). The rows stay unmarked and are told as rows without a note, with one sentence that the answer is the records with a yes of their own.
- A no among its notes shows that it notes the exceptions: then the rest counts. So does a rest over half of the rows or fewer. A row an earlier `rest` marked is no note of the reader's (`rest` in its entry).
- What it costs: where nearly all rows are rightly the answer and the reader noted a few of them with yes as well, the others are not counted. `note_found` asks for the exceptions alone beside a rest.

Related: docs/memory/workspace/assistant-side-read-notes.md, docs/memory/workspace/assistant-side-read.md
