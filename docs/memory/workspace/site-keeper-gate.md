---
name: site-keeper-gate
description: The Site keeper's permission at the gate of its jobs (site_keeper_gate.php): what is read and done, what the job's log says was not done, which tools a keeper is not given, who decides on a proposal
---

## Where is the permission asked?
- `ws_assist_gate()` for a job whose actor is the keeper (`ws_keeper_job_is()`); its duty is the one whose box it is (`ws_site_keeper_duty_node()`). The row is read at every question and never the job's copy, so a pause and a right taken away hold inside a running job. No keeper, no such duty, a mere proposal: everything is off.
- `ws_assist_job_settings()` puts the permission in the place of the box's areas, narrowing, addresses, servers, publishing and tier 3, so whatever reads a job's settings reads it too.

## What does it add to the box's gate?
- A kind outside the areas is read only by its name: by id, in a search and in the list of kinds the job is told.
- A change that stands by its name (`ws_keeper_by_name()`) needs it. Named, it is asked of nobody (`ws_change_keeper_writes()`).
- An MCP tool passes only from a service a person ticked (`site-keeper-services.md`), while its definition is the one allowed.

## Why is a held change not a card?
- Architect (2026-12-27): a keeper asks nobody. What the permission allows at once and the site's settings hold back is not done (`ws_keeper_gate_level()`). A card stands only where the plan says "Proposes", and where `data/config.php` names `WS_SITE_KEEPER_ALONE` false.
- The site's settings lower and never raise.
- Architect (2026-12-28), one exception: a person's yes to publishing, with its collection named, stands for the site's "Jobs that cannot be undone". `ws_keeper_publishes_own()`: `complete` alone, of a draft the duty made (`ws_keeper_own_draft()`). A page's publication is no tier 3.
- "Publishes after reading the web" is such a yes too, for the run's one new article or page (`ws_keeper_after_web_publishes()`); the plan does not drop it for the switch. Every other change of tier 3 stays behind it.

## What does the job's log say?
- One line for each reason a job: "Not done: outside the permission" with the names that lack (areas, kinds, changes; never a record), "Not done: the site's settings", or "Not done: words from outside were read" for publishing, which no permission lets through then (`outside_words.php`). Kind `not_done`, `ws_keeper_not_done()`.

## Which tools is a keeper not given?
- `ws_keeper_tools_not()`, each with its reason (`draft_post`: it writes past the guard); and `read_module` of the memory.
- A test is red for a new tool of a job until it is placed: held by the gate, or here.
- `ws_assist_tool_run()` asks `ws_keeper_call_refused()` once before any tool runs: a new check of a call as a whole goes in there.
- A page's design (`assist_design.php`) is held by its own area `page_design`, which only the ready duty "Mend the pages" holds: `site-keeper-page-design.md`.
- A reading in no area (`own:` in `ws_assist_reading_rows()`: orders, bookings, accounting, campaigns, the store's settings) is off, also for a duty whose `reads` names such a record: `read_site` of orders holds gift cards and commissions too. The record itself is read by `search_records` and `read_record`. What the site watches (`own:watch`) is told to the gate by its kind (`ws_assist_reading_watched()`) and open where `reads` names it.

## Who decides on a proposal?
- Architect (2026-12-27): an administrator who reads the report channel, may open the record and may change it (`ws_keeper_decides()`); one press.

## What of a job an outside application takes?
- An application agent's: `site-keeper-outside-agent.md`. One of Claude or of an MCP server is refused every read (`ws_assist_api_as_person()` finds no account for the keeper's number).

Tests: `tests/site_keeper_gate_test.php`. Tried on a sandbox with a job row made by hand (confirmed 1, 2026-12-27).

Related: docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/workspace-flows-assist-areas.md
