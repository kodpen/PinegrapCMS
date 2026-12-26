---
name: site-keeper-ahead
description: Site keeper, built for next year's leaps: a swapped model, runs of hours, event wakes, an outside agent as keeper, browsing, helpers; what each needs from the design today
---

## Why is this a file?
- Owner (2026-12-27): the plan counts next year's leaps. Each part says what is expected and what the design keeps open for it, so no step is built twice.

## What if the model changes?
- Expected: a better model every few months, the same name serving a new version.
- The duties, the permission, the notebook and the log are the site's; the assistant is a part that is swapped. Nothing stores a model's name as a rule.
- A swapped assistant or model runs the security test again before its first run; the person allows "another assistant" once.

## What if a run lasts hours?
- Expected: assistants that work for hours on one matter.
- A run is a job with a ceiling in tokens and in minutes, both settings. It writes where it stands to its notebook, and a run cut by a ceiling goes on at the next tick from that line.
- No step assumes a run ends inside one request of `job.php`.

## What if it should wake on events?
- Expected: less clock, more "when this happens".
- A duty's wake is a clock or a site event from the first step (the flows' events); the single wake covers "look again tomorrow".

## What if the keeper is an outside agent?
- Expected: assistants with their own schedulers and tools (Claude's scheduled tasks, an agent behind a push door, an MCP client).
- A duty and its wake are API resources: an outside keeper gets its wake as a request with the duty's brief (`workspace/agent-wakes.md`) and acts by the Site API under the same permission, checked by the site at each call.
- Its own scheduler is no way around the permission: a call outside a wake's run is an application's call with its key's scopes, nothing more.

## What if it can browse and use a screen?
- Expected: assistants that open pages and click.
- The keeper opens the site's own addresses as a visitor to check what it changed. The panel is never driven by clicks: every change goes through the change catalogue, where the gate and the journal are.

## What if it works with helpers?
- Expected: one assistant that starts others for parts of a duty.
- Helpers run inside the same run: one permission, one share, one line in the log. A helper is never a second keeper.

## What if it is cheap enough to run all day?
- The share, the ceilings and the counts are settings. The rhythm is the permission's, so a cheaper model does not wake more often by itself.

## What grows with all of this?
- Text that gives orders. The more the keeper reads and does alone, the more the guard of `site-keeper-permission.md` and the checks of `site-keeper-context.md` matter; every new source or tool is added with its line there.
- New tools arrive as MCP servers switched on in the permission, never built into the keeper.

## What is left out on purpose?
- A second keeper, a keeper over several sites, buying or paying outside the site, a keeper that changes its own permission, a voice that calls the owner.
