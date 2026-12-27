---
name: workspace-flows-assist-words
description: An assistant job's closing sentence on its card and in summary and answer follows what became of its changes; the card names a tagged record for each reader
---

## What does a finished job say of its changes?
- `includes/workspace/assist_words.php` (prefix `ws_assist_words_`), loaded where it is used. `ws_assist_words_kept()` keeps the assistant's own words in the job's `config.said` with how many changes stood and were applied then; `ws_assist_words_now()` makes the sentence of them and of the changes as they are; `ws_assist_words_renew()` writes it into `ws_assist_jobs.summary`.
- It is made again when an answer comes, each time the job settles (a person applies or dismisses, a page design is decided or taken back) and after "Undo" of a record's change. The card and the API read `summary`, so they follow.
- All applied at once: "Applied 1 change." and the assistant's words. Some waiting: the count alone. None applied and none waiting: "None of the proposed changes was applied."; taken back: "The applied changes were undone.".
- Words written while a change still waited ("a person must approve it") are out of date once it is decided. The card and `summary` then give the sentence alone; `answer` keeps the words after it, under "Written when it was proposed:", so a report the job wrote is not lost.

## Whose words are they?
- The job's own answer, until a question on the card is answered: then the words of the last answer. A reply under the card never replaces them.
- Symptom: the pill said "1 change applied" while the sentence, `summary` and `answer` still said that no change was proposed, or that it waits for an approval (#22260).

## What is not renewed?
- The values a box already gave its run: they are what the boxes after it were told. "Undo" after the flow went on changes the card and the job, not the run.
- A list job's `summary` is its counts; its `answer` follows the last record's own changes. A job answered before `config.said` was kept stays as it is.

## How is a tagged record named?
- On the card a tag in the closing sentence, a row's line, a question or "Its last reply" reads as its name for each reader (`ws_assist_words_named()`), by the rights a message's tag follows: who may not open the record reads its kind. One read for a page of cards (#22267).
- `summary` and `answer` keep the tag as written: a value also goes to places with no reader to ask.

Tests: `tests/workspace_flow_assist_words_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-answers.md, docs/memory/workspace/workspace-flows-assist-cut.md, docs/memory/workspace/workspace-flows-outputs.md
