---
name: site-keeper-record
description: The Site keeper's own row (ws_site_keepers): one a site, its states set up, paused and ended, who reads and changes it, the one function that says whether it is offered, GET /workspace/site-keeper
---

## What is the keeper's record?
- One row of `ws_site_keepers` (`includes/workspace/site_keeper.php`): which assistant is the keeper, its state, its permission and its report (JSON, NULL until a step writes them), its share of the day in percent (default 30), who set it up, who allowed it, when it ended.
- Nothing runs by it, and no screen or route makes one yet: `ws_site_keeper_create()` and `ws_site_keeper_move()` wait for the set-up screen.
- Architect (2026-12-27): the actor of its runs is a step of its own after this one, a number no user can have; the row needs no column for it.

## What keeps it one a site?
- The key: `living` is 1 on the keeper the site has and NULL on one that ended, and `uq_living` lets one 1 in and any number of NULLs. The write is tried without a look before it, so two presses at once and a second keeper meet the same refusal. Six presses at the same moment on MariaDB: one row, five refusals (confirmed 1, 2026-12-27).
- Why not a fixed id 1: an ended keeper stays to be read beside a new one, and its runs can name it.
- A refused press uses up an id, so the ids have gaps.

## Which states are there?
- `set_up`, `paused`, `ended`; `none` is no row at all. `ws_site_keeper_moves()` lists the ways: set up ↔ paused, both → ended. An ended keeper is never turned on again; the site sets up a new one.
- The move names the state it was read in, so of two people who press at once one moves it and the other is asked to look again.
- `ws_site_keeper()` reads the row each time and is never kept for the request, as a pause has to hold at once. With no living keeper it gives the last one that ended.

## Who may read and change it?
- An administrator (role 0) alone, `ws_site_keeper_may()`.
- Whether the site can have one: `ws_site_keeper_offered()`, asked by every screen, route and tool of the keeper and by nothing else. A keeper can be paused and ended where it is no longer offered.

## Why is nothing of it on the screen yet?
- Architect (2026-12-27): nothing is offered before it can be had, and no assistant speaks of the keeper before that. `WS_SITE_KEEPER_OPEN` is false in the code: it is offered nowhere, none can be set up, no row is drawn. `data/config.php` of a sandbox names it true.
- The step that brings the set-up screen turns it on, adds `pgset-ws-keeper` to the settings' search (`includes/settings/registry.php`) and takes `'mcp' => false` off the route.
- The row "Site keeper" of Site Settings › Assistants and agents is built (`site_keeper_card.php`), for an administrator: one sentence, and where the keeper is not offered the contact link after it. No pill, no lock, no word of a refusal; the same under a private label, as Pinegrap AI's own sentence is.

## What does the API give?
- `GET /workspace/site-keeper` (scope `workspace:read`, no MCP tool yet): offered, state, assistant and its name, share, when it was set up, allowed and ended. No route writes it.
- An assistant's key is refused though an administrator owns it: it answers whoever writes in a channel. The permission and the report's addresses are not in the answer; the steps that write them decide how they are told.
- Pinegrap AI is not given it: family `staff` of `ws_ai_parity()`.

## Tests
- `tests/site_keeper_record_test.php`: the real file over the baseline's columns in SQLite.

Related: docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/site-keeper-proofs.md
