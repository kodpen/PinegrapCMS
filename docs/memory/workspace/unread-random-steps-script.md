---
name: unread-random-steps-script
description: How the random walk over the Workspace's unread numbers is built again (#24276): sessions, steps, the count of its own, the sweep that opens everything, what made it ten times faster
---

## How is the script built again?
- PHP beside the sandbox, run inside its network (`ip netns exec pinegrap-<port>`; through the relay a look takes a second), the server with `PHP_CLI_SERVER_WORKERS=8`, a dump of the prepared database laid back before each walk, `mt_srand(seed)`.
- Two panel sessions and one device session a person; steps are a table of name => closure that picks an actor and posts the screen's own action to `api.php`. The mail coming in, the jobs, a guest's words and a deleted account go through the product's functions in the command line.
- Own count: user => channel => set of message ids, filled from new `ws_messages` rows, emptied by opening or writing, rebuilt by Mark as unread. New and newly read `ws_inbox` rows are logged beside the step, so the first wrong step is the shortest list.
- Every 30 to 45 steps one person opens all that the numbers lead to, and every number must be 0.

Related: docs/memory/workspace/unread-random-steps-hunt.md, docs/memory/workflow/sandbox-and-environment.md
