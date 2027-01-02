---
name: assistant-proposals-untried-hunt
description: Bug hunt (2027-01-02) over what the Assistant column, design proposal and cut-answer work of 2 January named as not tried: what was fixed, what was walked and read clean, what is left
---

## What was hunted?
- The roads named under "Could not verify" in #24403, #24408, #24410, #24425 and #24429, walked on a sandbox with a stand-in model.

## What was fixed? (#24431)
- Assistant column: "Show earlier lines" and a rewritten Context row lost the keyboard focus; a card whose press failed kept its buttons off and out of sight.
- A channel's page change: after a refused "Apply to the page" its buttons stayed off; decided in the Studio or over the API, the card was not drawn again for the others.
- A person's answer to a job's question, cut between its writes, could end the job as if nothing was said: `assist-answer-with-request.md`.
- "Approve all" said "the record changed meanwhile" of a change the write had refused or that still waited: `workspace-flows-assist-bulk-nothing.md`.
- The Studio told a person the box names that only the named people decide, where several approve: `workspace-flows-assist-page-design.md`.
- "1 changes" on a page change of one; "Ganzes Design" cut in the Studio's scope buttons.

## What was walked clean in a browser?
- The column by keyboard, without a model, an earlier talk, a talk of 430 lines, a question card, a change, the other panel screens, 1440 and 390 px.
- A proposal on a component's own page, the whole design and "Apply to the page" in the Studio; the channel card with the page open in an editor or changed since.
- A job with two deciders: each design counts 1 of 2, the second person writes it, "Approve all" leaves the cut design.
- German and Spanish: channel cards, column, Studio tab at 1440 and 390 px; no broken row, no sideways scroll.

## What was tried without a browser?
- The API: a page, a component, somebody else's, a closed one, a page that is gone. An outside assistant's answer, cut before each write. `pg_design_ai_set_apply()` with a cut design.

## What is left?
- A picture over the API was only read. `pg_assistant_chain.js` was not tried for a press that fails.
- The Studio's "open with somebody else" is also said of the person's own other tab.
- "Preview in the editor" stays on a card that several approve, and leads to the refusal.
