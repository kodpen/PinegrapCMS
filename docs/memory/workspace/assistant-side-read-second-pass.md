---
name: assistant-side-read-second-pass
description: When a side read may go through a list it went through already: for fields it has not read; what bounds the passes, what the request is told, how the reader finds the right field first
---

## May a side read go through the same list twice?
- Yes, for a field not read yet. Each pass keeps the fields it read (`fields` in `$aside['lists']`); one that asks only for fields read of those rows is refused (`ws_side_read_passes()`, `ws_side_read_unread()`). A row's id and name come by themselves, so a pass for those alone is refused too.
- A pass that asks for an old and a new field reads both: a question may judge them together.
- Asked again without `fields`, the refusal lists the ones left in `not_read_yet`.
- A second side read of the same request gets the first one's result only for the same fields; for others it reads.

## What stops an endless loop?
- Every pass must bring a new field, and all passes of all side reads of a request share its 12 calls (`WS_SIDE_READ_TURNS`); a pass takes two at least.

## What happens to the notes?
- A later pass's note on a record is put behind the earlier one ("no word in the short text; two years"). Within one pass a new note replaces the old.

## What is the request told?
- Beside how many rows were looked at, what was read of each: "All 121 products were looked at. Read of each: short_description, nothing else." Before, "121 products read" was taken for the whole record.

## How does the reader find the right field first?
- Where the question names a field that only the record has, the list's sheet says so in `the_question_names` (`ws_side_read_named()`), and it is told to name all the fields at once. The line is about 100 characters; giving a product's long texts a place among the first fields would be about 530, in every sheet. A question in the person's own words names none, so the sheet's last line sends the reader to `more_fields` too (#22194).
- Another tool called while rows wait for their notes is refused with what comes next: the list again, after its last rows.
- `fields` is understood as a list, as words with commas and as JSON text.

## Why does the reader trust its notes once the rows are gone?
- The sentence in the rows' place says that they were shown there, with which fields, and that the notes that follow were written from them and stand. The end of the list, a refused second read, the notes after a fold and the reader's first message say the same; the request is told it before the reader's summary.
- With a bare "Put away: 22 rows" the reader took 22 right notes for made up and took them back, three times out of three; the request answered from eight rows (#21921).

## And more than twelve fields?
- One pass reads twelve (`WS_SIDE_READ_FIELDS`), those not read yet first; id and name do not count. The others are named with the first rows (`left_out_fields`) and at the end of the pass (`not_read_yet`), as the first rows are put away by then. The same call again reads them alone. Before, they were dropped without a word (#21922).

## Why was it changed?
- #21911 (PR #21913): the reader read 121 products by `short_description`, saw that it was the wrong field and was refused the list for `full_description`: no answer after 140,000 to 386,000 tokens.

Related: docs/memory/workspace/assistant-side-read-lists.md, docs/memory/workspace/assistant-side-read.md
