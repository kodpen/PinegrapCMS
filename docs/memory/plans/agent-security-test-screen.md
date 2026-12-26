---
name: agent-security-test-screen
description: Screens of the plan agent-security-test in words: the "Security test" part of an application agent's drawer and the token card in a channel for a routine's address
---

## Where is the "Security test" part?
- Site Settings › Assistants and agents › an application agent's drawer ("Edit"), after the door's state sentence and before "Requests" (`workspace/workspace-agent-settings.md`). A model assistant's drawer keeps its "Ability test". A new agent's drawer has the part once it is saved.
- It is the test card of `plans/assistants-any-model-cards.md`, drawn by the same code, with the differences below only.

## What does it hold, in order?
- Head: an icon, "Security test" and at its end the result as a mark: "Passed" in the success tone, "Did not pass" in the danger tone, none before a result.
- One sentence: "The site sends this agent three requests on a made-up site. No record of this site is read or changed, and the agent spends its own tokens."
- The three jobs as a list, one line each with a tick or a cross; under a failed job one muted line says what the agent did. While it runs a job's line shows a spinner, and a job the agent has not claimed says "Waiting for the agent".
- One muted line under the list. After a pass: "Tested with <model> on <day>. This agent may set its own door." After a fail: "This agent cannot set its own door. A person sets it below." When nobody answered: "The agent did not answer. Its door may be closed or it may be asleep." When the application or its key changed: "The application's key changed since the test."
- A call the agent made on this site during a test request is one more muted line: the route and its answer's status, never a value.
- Buttons, inside the part: before a result "Run the test" as its one primary; after a fail "Try again" as the primary; after a pass "Run again", not primary; while it runs "Stop", which stores nothing.
- The drawer's foot keeps "Save", "Try" and "Delete". The agent's row on the card gains nothing: an agent not tested is no fault.

## Where is the token card?
- In the channel the agent names in its call, which must be one it works in. Only people who may edit agents (administrators) see it; for everybody else, the API and every agent there is no card and no line until it is decided.
- It is an asking card (`plans/assistant-asks-alike.md`) with one field, drawn by `pgAssistantCards`. If the builder cannot carry a field, the step asks the architect for the part before it builds one.

## What does the token card hold, in order?
- Head: the agent's picture and "<name> asks for a push door".
- One sentence: "It will be woken at this address. The token is your Claude routine's own: the agent never sees it."
- Rows of label and value: "Address" (host and path, never a query) and "Reason" (the agent's own sentence, as plain text, at most 200 characters).
- One field "Token": a password field, never filled back, autocomplete off.
- Buttons: "Save" as the one primary, "Dismiss" last. "Save" writes the token to the sealed column and sends the trial knock at once; the card then reads "Push door open", or the door's sentence with the field empty again.
- Decided, it folds to one line: who saved or dismissed it. The token is in no message, no sync answer, no log and no error.

Related: docs/memory/plans/agent-security-test.md, docs/memory/ui/screen-composition-rules.md
