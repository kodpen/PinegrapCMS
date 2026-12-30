---
name: site-keeper-services
description: The connected services (MCP servers) of a Site keeper's duty: a person's tick for each on the step "Permission", what a duty does without it, what a tick covers, where it is kept
---

## When does a duty use a connected service?
- Only when a person ticked it on the step "Permission". A service receives what the run knows, the records it read and what it read from outside included, and its row says so. Off at first.
- Without the tick the duty does not use the service at all, whatever was read before: its job has no such server (`ws_keeper_duty_box()`, `ws_keeper_allows_tool()`).
- There is no card for a single call: a proposed call runs with the account of the person who asked, and a keeper asks nobody (`site-keeper-gate.md`). The answer would come after the run has ended.

## Does a duty with a ticked service publish by itself?
- No. Architect (2026-12-29): the mark of the service on the duty holds its publication, whether the run called it or not, as an order of calls is no guard. The publication waits as a card that says "This duty uses a connected service, so a person puts this on the site." (`service` of `ws_keeper_held_more()`).
- It holds what is new to visitors: a page or an article put on the site, an answer to a comment, a comment let through (`ws_keeper_services_hold()`). It is asked before the write and again right at it, with the permission read anew: a tick given while something waits (the second check, the quiet hours) holds that too. Neither the second check nor the end of the quiet hours lets it out.
- Architect (2026-12-30): the mark holds publication, not sending. That is enough while no duty area holds an act that writes to a customer; the day one does, the service's mark holds that act too.
- A tick taken away gives the right back to the next run: a run that was given a service as it began, or asked one since (`service_asked` on its job), waits to its end (`ws_keeper_services_had()`).
- No other right of the duty passes it: "Publishes after reading the web" and the switch for words from outside do not.
- Everything else the duty may do goes on as before: drafts, changes of what is on the site already, a comment hidden or deleted. A service without its tick changes nothing.
- The run is told at its start that what it publishes waits (`ws_keeper_services_brief()`), and the service's row says it on the step "Permission".

## What becomes of a service without its tick?
- It stays in the plan as a wish. The run is told at its start which services it has not, so it loses no turn on them, and its log says it once ("Not done: the connected service is not ticked in the permission", `ws_keeper_services_brief()`).
- The keeper's page says "A service waits for your tick" beside the duty; "Change" there leads to the tick.

## Who gives a tick, and how long does it hold?
- A person alone (`on.services` of "Allow and start"; one turned off goes as `off.services`). A tick in the assistant's plan is dropped (`ws_keeper_plan_over()`).
- It stands in the duty's `services`, by the server's number. A permission given before this has none, so nothing is ticked.
- It holds for the same words of the duty and the tools that were shown: another text, a new tool or a changed one asks again (`ws_keeper_services_stay()`).
- Who may not connect a service ticks none; a tick that stood stays.

## What about a flow's own box?
- The box "Complete with an assistant" and its MCP tools are as before: their settings are a person's.

Tests: `tests/site_keeper_services_test.php`, `tests/site_keeper_gate_test.php`.

Related: docs/memory/workspace/keeper-permission-step.md, docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-after-web-reads.md
