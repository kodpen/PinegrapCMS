---
name: assistant-side-read-whole-texts
description: How a side read judges a long text it saw only the start of: rows left open, shown once more with their texts whole, up to 12,000 characters; a text longer still stays "not judged"
---

## And a row only the cut part decides?
- While cut rows lie on the table `note_found` has `open`: the ids are marked neither yes nor no, also by `rest`. After the last rows the site shows them again with their texts whole (`ws_side_read_hand_whole()`), 30 rows a list and 12,000 characters a text at most (`WS_SIDE_READ_ONE`), and their new notes take the place of the earlier ones (#22479).
- Shown only while 2 calls are left. Those not shown, or not readable by their id, stay in the list's `unread`: counted and named to the request as "not judged", never as a no. One the reader opens by its id later leaves it.
- Before, the reader had no `read_record` while it took notes, was not told how to open a row, and guessed from the first words.
- Scripted model with short tool texts, characters sent divided by 3.3, 125 products of which 30 have 1,200 characters (2026-12-28): none open 13,500 tokens, 5 open 17,600, 30 open 26,900, the 30 by `read_record` in one turn 32,800.

## Where does the whole text come from?
- From `read_record` where the list's own read by id does not give the field (a product's `full_description` and `details`). That tool gives a text of 2,000 characters, markup included. For the rows of a list the side read asks it for 60,000 (`WS_SIDE_READ_RAW`), through the same tool call, so with its rights, permissions and contact values.
- A record the reader opens by itself still comes with 2,000 characters a text; `shortened` names the cut ones, and such a record stays among those not read to the end.
- Before, a row shown "whole" ended after 2,000 characters of HTML without a mark, and what stood later counted as a no (#22620). In the first pass a text whose first 2,000 characters were mostly markup looked complete as well.

## And a text longer than what is shown?
- It ends in the side read's mark `…[cut, N characters in all]`. A yes from what was shown stands; without one the row stays open and is named as not judged, also where the reader said no.

Related: docs/memory/workspace/assistant-side-read-lists.md, docs/memory/workspace/assistant-side-read-notes.md
