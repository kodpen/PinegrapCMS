---
name: workspace-flows-assist-words
description: An assistant job's closing sentence on its card and in summary and answer follows what became of its changes; the card names a tagged record for each reader
---

## What does a finished job say of its changes?
- `includes/workspace/assist_words.php` (prefix `ws_assist_words_`), loaded where it is used. `ws_assist_words_kept()` keeps the assistant's own words in the job's `config.said` with how many changes stood and were applied then; `ws_assist_words_now()` makes the sentence of them and of the changes as they are; `ws_assist_words_renew()` writes it into `ws_assist_jobs.summary`.
- It is made again when an answer comes, each time the job settles (a person applies or dismisses, a page design is decided or taken back) and after "Undo" of a record's change. The card and the API read `summary`, so they follow.
- All applied by the job at once (Pinegrap AI, a model, an MCP agent, which write before that is known): "Applied 1 change." alone, as below.
- Claude and app agents, whom the changes route told the outcome (`config.said.told`), of no change they made through `/tools`: the count and their words.
- Some waiting: the count alone. Then "Applied 1 of 2 changes.", "None of the proposed changes was applied." or, after "Undo", "1 change undone.", where the card's pill reads "Undone" once none is left applied.
- Words written before a change was applied ("a person must approve it") are out of date once it is, by a person or by the job, even those that claim it is done. They are not searched for "waits": the next wording would be missed. The card and the box's `summary` give the sentence alone (`config.said.short`); the job's `summary` and the box's `answer` keep the words under it, after "Written when it was proposed:" (keeper: `keeper-run-words.md`).
- A proposal a newer one replaced is not counted: a record's is logged as `replaced`; a page design is one dismissed by nobody (`decided_by` 0) with a newer design of its page in the job.
- Every way back writes the sentence itself, as nothing settles then: `ws_agent_undo_said()` and `pg_design_ai_revert()`. Symptom without it: the card said "1 change applied" of a page design taken back.

## Whose words are they?
- The job's own answer, until a question on the card is answered: then the words of the last answer. A reply under the card never replaces them.
- Symptom: the pill said "1 change applied", the sentence that none was proposed or that it waits (#22260).

## What is not renewed?
- The values a box already gave its run: they are what the boxes after it were told. "Undo" after the flow went on changes the card and the job, not the run.
- A list job's `summary` is its counts; its `answer` follows the last record's own changes. A job answered before `config.said` was kept stays as it is.

## How is a tagged record named?
- On the card a tag in the closing sentence, a row's line, a question or "Its last reply" reads as its name for each reader (`ws_assist_words_named()`), by the rights a message's tag follows: who may not open the record reads its kind. One read for a page of cards (#22267).
- A value that leaves the card holds no names of records: in `summary`, `answer` and `questions` a # tag reads as a word of its kind ("a product", `ws_plain_refs_neutral()`), so two products of one sentence read alike. A mentioned person keeps their name (`ws_assist_words_values()`).
- A tag the model wrote with `&lt;` or without its brackets is kept as the tag it is, and any tag goes where the name the job's person may read stands beside it (`ws_loose_tags_read()`, `kind-tags.md`). The card's sentence and questions, and the box's values, read words kept before the same way. A list row's line does not: it also holds a record's values (#22395).

Tests: `tests/workspace_flow_assist_words_test.php`, `tests/workspace_answers_record_names_test.php` (the reader's rights).

Related: docs/memory/workspace/workspace-flows-assist-answers.md, docs/memory/workspace/workspace-flows-assist-cut.md, docs/memory/workspace/workspace-flows-outputs.md
