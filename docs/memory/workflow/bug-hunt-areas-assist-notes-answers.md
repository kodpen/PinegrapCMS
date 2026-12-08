---
name: bug-hunt-areas-assist-notes-answers
description: Bug hunt of the assistant box's working notes and of the answers on its work card (2026-12-08): the rule offered in a non-Latin script was lost; what read clean, what is left
---

## Which area was it?
- The flow box "Complete with an assistant": "Keep working notes" (`includes/workspace/assist_notes.php`), the rule offered after a dismissal with "Add to memory", and the answers to a job's questions on its card and a decider's reply under it (`assist_answers.php`), with their part of `assets/js/workspace_assist.js`. `assist_card.php` and `assist_jobs.php` were read only.

## What was fixed?
- A rule the assistant offered in Cyrillic (or another script) never reached the done card: `ws_assist_notes_rule_text()` took the quotes off with `trim()` and a list holding `“ ” « »`, which works on bytes. A last letter sharing a byte with them (`р`, `л`, `Ы`) was cut, the text became invalid UTF-8 and was read as empty. The quotes now go through a `/u` regular expression; test `test_workspace_flow_assist_notes_rule_text_keeps_other_scripts`.

## What was read and found clean?
- Notes: the line and entry caps (500 characters, 20 notes, the entry's 4,000), the same note moved to the end, the entry found by its tag, the per-job cap of 5 (the job is read again at each tool call), reading the entry last only while `notes` is on and the person may read it, "Add to memory" only for a decider of a dismissed proposal, once.
- Answers: the answer's one-line cut, "Leave it" with no request, the double answer guarded by the row count, the token budget, who is read (deciders as they approve), the cap of 5 replies, a reply told apart from an answer by its item, the replaced proposal (dismissed with `decided_by` 0, so it never asks for a rule), the Enter key and the buttons disabled while sending in the JavaScript.

## What is left, and why?
- The rule's question (`ws_assist_notes_ask()`) joins items on the change's type: for translations and page text the item's type is `page`/`form`, so the record's title is missing from the data the model reads. Small harm, left.
- A list job whose every reached record asked a question and whose every answer's request failed ends as failed (`ws_assist_list_failed()` in `assist_list.php`), while a one-record job does not. A behaviour of the job's settle, outside the area's files; not changed.
- A reply under a card while the job is running (not waiting) is not read and gets no answer; memory describes replies as read only while the job waits, so it is no fault.
