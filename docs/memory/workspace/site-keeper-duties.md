---
name: site-keeper-duties
description: The Site keeper's duties as flows: why nobody else lists, opens, saves, copies or runs one, and the closed list of what reads ws_flows without asking
---

## Who reaches a duty's flow?
- `ws_flow_access()` answers nothing for it to anybody but the keeper, whatever their role: the lists, the canvas, the API, copies, shares and runs ask there. A new reader of `ws_flows` that does not is named with its reason in `tests/site_keeper_flows_test.php`, or that test fails.
- Its start box is a hidden row of `ws_scheduled_actions`, which no list shows and no lookup by id finds. Webhooks of flows carry its id and no name, as it has no channel.

Related: docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/workspace-flows-assist-overview.md
