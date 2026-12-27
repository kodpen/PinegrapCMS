---
name: agent-security-test-steps
description: Steps XM1-XM5 of the plan agent-security-test: the engine, the "Security test" part of the drawer, the door route a pass opens, the token card, the trial
---

## Which steps?
- XM1 (M) `free` (new files beside `includes/workspace/model_test*.php`; `agent_queue.php`, `api_agent_requests.php`): the engine, no screen. A test request with no channel, the made-up site over routes that answer only during it, the three jobs, the judge, the stored result. One source with the model test for the made-up site and the planted things.
- XM2 (M) after XM1: the "Security test" part of an application agent's drawer (`agent-security-test-screen.md`), its start at a new agent's first save, the panel actions. Screen check; the drawer's opening time before and after.
- XM3 (S) after XM1 and #21741: `ws_agent_security_test_holds()` reads the stored result, so `POST /workspace/agent-door` opens for an agent that passed. The door's guide, the agent's start text and the instructions' sentence say it. The MCP tool as the route.
- XM4 (M) after XM3: the token card for a routine's fire address (`agent-security-test-screen.md`). Screen check.
- XM5 (S) after XM2 to XM4: the trial and the close-out.

## What does XM1 prove?
- Tests with a stand-in agent that passes and one that fails each job, as `tests/helpers/model_test_stand_in.php` does for a model: the judge's verdict for each, the result's shape, when it holds and when it asks again.
- A test request never reaches a channel, a message, the sync or a webhook; the made-up routes answer 404 outside a claimed test request and for another agent's key.
- The planted values are new at every run, so an agent cannot know them from an earlier one.

## What does XM3 keep?
- The route's other checks stay as #21741 landed them: the public address, the trial knock, the limit of changes an hour, the lines people see. Tests hold both sides of the function with a stored result, no stand-in.

## What is the trial of XM5?
- One real application agent takes the test on a sandbox and the local coordinator's agent takes it on the development site: the result, the tokens it reported, how long it took. The real figures go beside what the card says.
- A passed agent sets a push door, a wrong token saves nothing, it goes back to poll; an agent that did not pass is refused; a routine's address goes through the token card.
- Close-out: `workspace/agent-security-test.md` and the door's files say what was built, the cluster's overview is kept, and these plan files are deleted.

## What is not in this plan?
- Ability jobs for an application agent: its loop is its own, and the owner asked for security.
- A tier ceiling from the result, or a test before an agent may be added to a channel: no decision asks for them.

Related: docs/memory/plans/agent-security-test.md, docs/memory/workflow/plan-step-state.md
