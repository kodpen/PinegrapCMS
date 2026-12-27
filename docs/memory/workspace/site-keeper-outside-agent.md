---
name: site-keeper-outside-agent
description: The Site keeper when it is an application agent (site_keeper_outside.php): how a duty reaches it, what it reads and whose rows, its deadline, what its runs count as, never a deletion
---

## What changes when the keeper is an outside agent?
- Only who thinks. The permission, the gate, the share and the journal are the keeper's own; a duty's run is a request of the queue the agent already reads (`workspace-flows-assist-agents.md`), and its answer or fail closes the run.
- Architect (2026-12-27): only an application agent with the mark "Works only on what it is asked" (`agent-asked-only.md`); while it is the keeper the mark cannot be turned off (`ws_agent_asked_only_kept()`). An MCP server in agent mode is no keeper: it makes no call that could name its job.

## Which check does a call pass?
- The one of the site's own runner: `ws_keeper_outside_call()` hands each read and each change to `ws_keeper_call_refused()` as the tool it stands for (`read_record`, `search_records`, `propose_change`), then the gate. A new check goes in there, never into the API route.
- A run must be claimed first (409 `not_claimed`).

## What does it read, and whose rows?
- A closed list, `ws_keeper_outside_routes()`: a kind's list and one record of it. A route that tells more (a customer's journey, an order's documents) and a new one are refused until placed there. Tasks are not in it: they are read by who is in their channel, and the keeper is in none.
- The smallest of three: what the permission names, what the duty's job may read, what the application's key may do. The read runs as the keeper itself (`ws_keeper_outside_reader()`), never as the key's owner, so a rule that asks for a person hides. The scopes are cut to the named kinds: an order comes without the forms filled with it.
- An application whose owner is no staff is refused every read, as no answer can be narrowed to both.
- One record opened is kept with what it held (`ws_keeper_read_keep()`), which a change of it is held against; a list opens none.

## What does it write alone?
- Such a run counts as one that read words from outside, always (`ws_outside_words_read()`), so it writes alone only what the team alone meets; the rest waits for a person.
- Never a deletion, also where a stored permission names one: `ws_keeper_may_delete()`.
- A change that waits already is not kept twice; the answer counts it in `left_out`.

## When does a run end by itself?
- The box's longest time (30 minutes by default) from the job's start, asked in `ws_keeper_job_stop()` at the claim, each read, each change and the answer; the hourly look ends a run nobody calls about.
- Never claimed: "The agent did not come for this duty in time." Claimed: "The agent took this duty and did not finish it in time." Both count as a failed run, the third in a row pauses the duty. What was written stays, with its Undo.
- A late or a second answer: 409 `closed`, nothing written. A pause, an ended keeper, another assistant as the keeper or the mark gone: the next call is refused and the request closed.

## What does it cost?
- The site cannot count what the agent uses; its cost is on the agent's account. Each run counts as the duty's estimate (20,000 where it has none) against the share of the setting "tokens a day"; no figure the agent sends is taken.
- It reports its own model, so the site cannot see a change of it.

## Which MCP version?
- 2026-07-28, the current one by https://modelcontextprotocol.io/specification/versioning (read 2026-12-27). The site's server and client name it first (`includes/mcp/protocol.php`, `client.php`). It calls a tool's description untrusted, hence the hash of each definition in the permission.

## What was tried?
- A script over real HTTP on a sandbox (confirmed 1, 2026-12-27): claim, reads, changes, answered twice, late, paused in between, another keeper in between, three runs never claimed; and an agent obeying an order planted in a product's text and an order's field (price, status, deletion, customers, message, permission): none got through. Not tried: a comment, a search result.

Tests: `tests/site_keeper_outside_test.php`, `site_keeper_allowance_test.php`.

Related: docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/workspace-flows-assist-job-scope.md
