---
name: walk-in-queue-desk-services
description: Walk-in queue Desks tab: a desk's Edit (name and services, in any state), the "No desk calls" warning, the Set-up save's notice, and why a place with an uncovered service still opens (#14342)
module: walk_in_queue_places
---

## How are a desk's services changed?
- A row's Edit opens the "Add desk" drawer filled, titled "Edit desk", fill "Save" (`queue_place.js` fills it; the link `&edit=<desk id>` fills it from the server). It reads through `pg_waiting_desk_input()` and writes with `pg_waiting_desk_save()`.
- In any state, open and paused too: a number already called to the desk stays its own; Call next and its Waiting list follow the new services from the next request. The drawer offers the place's present services only, so a save drops a removed service's key.
- A service no desk serves (`pg_waiting_services_uncovered()`, pure) is told, not refused: a warning line above the desk rows, "No desk calls: …", and the Set-up save's notice names it with the way out (the Desks tab). A new service is not ticked on every desk by itself.
- Symptom (#14342): a service added after the desks took numbers no desk ever called; the only way out was to close, remove and re-add each desk. Fixed in #14393.

## Why is an uncovered service told, not refused?
- Architect (2026-12-08, #14342): "Open the queue" lists `desks` only when no desk serves a present service (`pg_waiting_place_missing()`, `walk-in-queue-places.md`). Refusing a place with one service uncovered would stop a place that works today.
- Not done: a new service ticked on every desk by itself (a desk set to one service would change unasked), hiding an uncovered service from the number page, a new API route.

Related: docs/memory/commerce/walk-in-queue-places.md, docs/memory/commerce/walk-in-queue-desk.md
