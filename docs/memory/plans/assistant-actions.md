---
name: assistant-actions
description: Plan (owner 2026-12-23): Pinegrap AI and Claude (MCP too) do a person's everyday work, tasks, plans, whole products with variants, and fill an open screen's fields; steps AA1-AA22
priority: 7
---

## What is asked?
- Owner (2026-12-23, `workflow/decisions-made-product-313.md`): the assistant carries out the interface work that is not about security: a task's field, a step ticked, a task given to somebody, a plan drafted for you, the company's plans, work given out from a talk, a channel or its decisions.
- It fills the fields of the screen you have open and never presses Save; or it drafts and you approve in the talk. Every field of a product, variants and categories too.
- Claude does the same from the desktop app over MCP, and sees the screen if a road exists. Neither assistant is a feature behind: "tek motor".

## What was found?
- `assistant-actions-census.md`: five trials on a dev site and the code read. Mail is its own plan, `pinegrap-ai-mail-actions.md`.

## Which rules bind every step?
- One engine: an action is a kind, or a field of one, in `ws_change_types()`, written by the function the screen's own save calls. Pinegrap AI reaches it with `propose_change`, Claude with `workspace.changes.propose`; a direct route takes the same field in the same step.
- Rights: the asker's own, inside the application's or the connection's permissions. A person applies, by a card or a leave (`workflow/decisions-made-product-234.md`); what cannot be undone asks every time.
- Not security: never users, roles, permissions, Application Access, keys, sign-in, the firewall or payment accounts (the list in `plans/assistant-reach-settings.md`); no fill on those screens.
- No assistant presses a button or moves the person to a screen.
- No schema is expected; a step that needs one stops and asks.

## Steps (claim as `[plan:assistant-actions] AA<n> — <topic>`)
The plan's holder marks lines `free`; a line without the word waits.

- AA1 (M) `free` Several new records in one answer; no answer names a card that is not there.
- AA2 (M) `free` The register both ways and over MCP.
- AA3 (S) `free` No raw tag in an answer; the leave card closes; the job goes on after "Apply all".
- AA4 (M) after AA1: a task whole in one proposal.
- AA5 (M) after AA4: work given out, or changed, as one card.
- AA6 (M) after AA4: from a talk to work, decisions and messages.
- AA7 (M) `free` Plan items for people, a department, the company.
- AA8 (M) after AA7: a person's own plan drafted.
- AA9 (S) `free` A product made by the API or an assistant can be shipped.
- AA10 (M) after AA9: the product fields the API lacks.
- AA11 (M) after AA10: the product fields Pinegrap AI lacks.
- AA12 (M) after AA11: a product's sale settings, for both.
- AA13 (L) after AA9: a variant product in one proposal.
- AA14 (M) `free` Fill the open form: the engine.
- AA15 (M) after AA14: the product screen.
- AA16 (S) after AA14: Claude's half in the panel's talk.
- AA17 (M) after AA14: the screen over MCP.
- AA18 (S) `free` What a Claude connection may do.
- AA19 (M) after AA13: the guide and the skills say it.
- AA20 (M) after AA2: the tools only Pinegrap AI has.
- AA21 (S, the architect's) after AA2: steps for the rows AA2 marks owed.
- AA22 (S, the architect's, with the test coordinator) Close-out: the owner's list asked of both assistants on a sandbox, the lasting rules to `workspace/`, `api/` and `commerce/`, the `[NEW]` line, these files deleted.

## Where is each step written?
- AA1-AA3: `assistant-actions-steps-engine.md`. AA4-AA8: `-steps-work.md`. AA9-AA13: `-steps-products.md`. AA14-AA17: `-steps-screen.md`. AA18-AA21: `-steps-claude.md`.

## In which order?
- The seven `free` steps start together; AA3 and AA14 both draw under an answer, so the later PR names the earlier.
- A step stays near 1,000 changed lines; AA13 is two PRs if it grows past that.

Related: docs/memory/plans/pinegrap-ai-claude-parity.md, docs/memory/plans/assistant-reach.md, docs/memory/plans/pinegrap-ai-mail-actions.md
