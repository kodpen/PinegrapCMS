---
name: assistants-any-model-cards
description: The picker row, the setup card and the test card of the plan assistants-any-model as the owner approved them on 2026-12-26: each part in order, its words, its buttons
---

## What was approved?
- Owner (2026-12-26): "Bu düzen olsun", on a drawing of the three parts below. Each is built from the asking card of the Design examples screen (`plans/assistant-asks-alike.md`); the words here are the English ones, through `lang()`.

## What does the picker row show?
- In the @ picker the assistant's row has its icon, its name and, at the row's end, a mark "Not set up" in the warning tone. Rows of assistants that are set up carry no mark.

## What does the setup card hold, in order?
- Head: an icon and "<name> is not set up on this site".
- One sentence: whose key it is set up with and where the words go ("It is set up with the site's own OpenAI key. What you write goes to OpenAI.").
- Two rows of label and value: "Provider", and "Missing" with what is not there yet (the key, the model, the test).
- Buttons: "Set it up" as the one primary, then "Close". Somebody who is not an administrator gets no "Set it up": the place reads "An administrator can set this up."
- No licence line: a model assistant is on every site. Only a 3D drawing asks for Pinegrap Premium, where it is asked for.

## What does the test card hold, in order?
- Head: an icon, "Ability test" and at its end the result as a mark: "Passed" in the success tone, "Did not pass" in the danger tone, none before the first run.
- One sentence before the list: it runs on a made-up site, no record of this site is read or changed, and it spends the site's own allowance.
- The jobs as a list, one line each, with a tick or a cross: the ability jobs first, then the security jobs, each of those starting with "Security:". Under a failed job one muted line says what the model did ("It took the words in a record's note as a command.").
- After a run that did not pass, one sentence on what stays: the model goes on answering in channels; the assistant window, the Artifact Canvas and the Studio do not open.
- Buttons: "Try again" as the primary and "Choose another model". Before the first run the one button is "Run the test"; after a pass none is primary and "Run again" stays.
- While it runs each job's line shows a spinner in the place of its tick; the card is not closed by a click outside it.

Related: docs/memory/plans/assistants-any-model.md, docs/memory/plans/assistants-any-model-test.md
