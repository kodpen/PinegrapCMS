---
name: site-keeper-hand-over
description: What the Site keeper cannot solve becomes a task (site_keeper_hand_over.php): the tool hand_over, one open task a matter, whom it is given to, what its text never holds, when no task is made
---

## How is a matter handed over?
- The tool `hand_over` of every keeper's run: the matter, what it saw, what it tried, the records it opened. Three a run.
- One open task a matter: its duty with its first record, else with its words (`ws_keeper_matter()`). A later run adds a note to it. Once a person closed or binned the task, a new one is made.
- Which task a matter has is kept with the job that made it (`handed` of its config), so it is known as long as the job is.

## Whom is it given to?
- The members of the team whose tag or full name stands in the duty's own text (`ws_keeper_hand_to()`); a single word or a name two members share names nobody. With none, the administrators.
- The plan holds nothing of it: it is read from the text the person wrote, at each hand-over.

## What does its text hold?
- What it claims is judged as a change's is: a link no visitor opens, an amount or a record's number the run did not read is refused (`ws_keeper_unread_refused()`), as guests of a channel may read a task.
- What the notebook refuses is refused here too (`ws_keeper_line_refusal()`). Tags are taken out of the assistant's words, and its note asks no assistant.
- A run that knew words from outside says so in the task, and its title is the site's own words alone.

## When is no task made?
- A refused hand-over holds back the answer written in the same turn (`ws_ai_holds_answer()`), as that would tell of a task that is not there.
- In the trial week, before the yes of an older permission (`keeper-older-permission.md`), and where `WS_SITE_KEEPER_ALONE` is named false: the run says the matter in its answer.

Tests: `tests/site_keeper_hand_over_test.php`.
Related: docs/memory/workspace/site-keeper-notebook.md, docs/memory/workspace/site-keeper-gate.md
