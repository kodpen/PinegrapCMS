---
name: workspace-flows-assist-told-outcome
description: What the assistant of a flow's "Complete with an assistant" box is told of the fate of its changes while it writes its answer: neither applied nor waiting at "Applies"; the two sentences of the card
---

## What is the assistant told of the fate of a page design?
- It writes its words before the site applies the changes or holds them for a person, so it cannot know which it will be. The site says that itself, before the assistant's words (`workspace-flows-assist-words.md`).
- At "Applies" the description of `read_page` says that the design is written once the answer is in, or waits where something asks for a person (a content rule, a photo, the page open in the Studio, a second pair of eyes), and asks for neither claim. At "Proposes" it says that a person applies it. Code: `ws_assist_design_level_told()`, `includes/workspace/assist_design.php`.
- Symptom: the page showed the new design, while the card, `summary` and `answer` read "Applied 1 change." and then that it waits for a person's approval (#22306).

## What do the job's own rules say?
- One line of `ws_assist_system_prompt()`: the job's permissions decide what becomes of each change and the site writes it, so the assistant says neither that something was changed nor that it waits. It holds no level, so the prompt stays the same bytes from turn to turn. Symptom before: after "Applied 1 change." of a record, `answer` said that a person still has to approve it.

- The shared rule "you only propose, and a person decides" is given to a job without the person: profile `job` of `pg_ai_prompt_rules()`, put in as the job starts (`ws_assist_words_started()`). The second pair of eyes keeps the assistant's.

## What does propose_change answer in a job?
- Where the job's gate answers `apply` for the whole change: "Kept for this job, not done yet; the site writes what became of it", and no person (`ws_assist_words_note()`). At "Proposes", and in a talk: "the person who asked applies it".
- A chain and a change over many records are never applied by the job itself, whatever the level, so their notes may name a person.
- Symptom: with the job's rule alone put right, 6 of 9 answers still said that the applied change waits (#22422). Words told to a model lower that; what keeps it out of `summary` is the site's own line (`workspace-flows-assist-words.md`).

## What do the page tools say?
- They serve the windows and the jobs alike, so their words promise no person's press: `read_page` with the request's own changes in it says "They are not on the site yet", `replace_text_many` that its places are shown with the proposal. A tool that names a person's press is right only where the job cannot write the change either (`bind_list`, a photo: the Studio applies them).

## What are other assistants told?
- Claude and app agents: the answer of the changes route says of each change whether it was applied or waits. An MCP agent's changes come with its answer; its hand-over says that each is applied or waits, as the job's permission says.

## Where does the card's sentence end?
- The card and `summary` take the first two sentences (`ws_assist_two_sentences()`, at most 500 characters). A full stop inside a quotation ("…", “…”, «…») ends none; symptom: a card that stopped in the middle of a quoted text.

## What does the proposal under the card say once it is decided?
- Its summary, or the answer's first words where the assistant gave the page none, under "Written when it was proposed:" (`ws_assist_design_summary()`). Symptom: "waits as a proposal" right above "Applied by the job itself" (#22593).

Tests: `tests/workspace_flow_assist_words_test.php`, `tests/ai_prompt_rules_test.php`, `tests/workspace_assist_design_test.php`, `tests/design_look_test.php`, `tests/workspace_flow_assist_jobs_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-words.md, docs/memory/workspace/workspace-flows-assist-page-design.md
