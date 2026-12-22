---
name: assistant-files-cards-hunt
description: Bug hunt of the files an assistant reads and the cards of its talk (ai_files.php, ai_cards.php, api_claude_talk.php, #17686), 2026-12-22: eight faults fixed, what read clean, what was left
---

## What was fixed?
- An answer to a request carrying only a photo was sent back once with the order to read the photo with read_file, which refuses pictures; the model could then say that it cannot see it (`ai-read-file.md`).
- A document or proposal longer than one tool answer came back from read_card without its end; a proposal's value past 4,000 characters was cut for Claude too (`assistant-talk-cards-read.md`).
- A Word file was read without the `[p N]` numbers that a change of its paragraphs names.
- A .csv gave no version, so saving over it was always refused, and no separator; one the reader cut (over 200 columns) counted as read whole.
- A locked PDF was sent as a document and the model's service refused the whole request.
- A .csv in UTF-16 was read as one cell a line with NULs, in the preview too (`platform/office-csv-preview.md`).
- A scanned Word file and an empty file gave an empty text with no word about it.
- A fifth document of an answer took the first one's place unsaid (`assistant-result-cards.md`).

## What read clean?
- Who may read: a deleted message, a channel closed to Pinegrap AI or not the asker's, a mailbox room; a card of another talk, another person or before New conversation; a closed request (409); another person's request for the asker's own session (404).
- Cuts fall on whole characters; Windows-1254 and UTF-16 text files are read right; a PDF deleted since is said in words; a card whose file is gone says "gone".
- Claude's document and work routes: the limits, the dry run, a report button only for a report the asker may open, the list kept at its newest rows under a lock.

## What was left?
- A PDF read a second time in one request is not shown again, but the answer still says it follows after this step; the model has it already.
- The work list drops its oldest rows past its limit, a report's row and link button with them.
- Claude's document route does not say that an older document made room; its description does ("An answer shows the newest four").

## How was it checked?
- Unit tests, each red first, and the tool functions run on a sandbox's database with one file of each kind; no model answered.

Related: docs/memory/workspace/ai-read-file.md, docs/memory/workspace/assistant-talk-cards-read.md, docs/memory/workspace/ai-reads-hunt.md
