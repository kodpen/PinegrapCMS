---
name: walk-in-queue-desk-services
description: Walk-in queue Desks tab: a desk's Edit, the "No desk calls" warning, what a refused desk, number or Set-up save keeps in its boxes, why a place with an uncovered service opens (#14342)
module: walk_in_queue_places
---

## How are a desk's services changed?
- A row's Edit opens the "Add desk" drawer filled, titled "Edit desk", fill "Save" (`queue_place.js` fills it; the link `&edit=<desk id>` fills it from the server). It reads through `pg_waiting_desk_input()` and writes with `pg_waiting_desk_save()`.
- In any state, open and paused too: a number already called to the desk stays its own; Call next and its Waiting list follow the new services from the next request. The drawer offers the place's present services only, so a save drops a removed service's key.
- A service no desk serves (`pg_waiting_services_uncovered()`, pure) is told, not refused: a warning line above the desk rows, "No desk calls: …", and the Set-up save's notice names it with the way out (the Desks tab). A new service is not ticked on every desk by itself.
- Symptom (#14342): a service added after the desks took numbers no desk ever called; the only way out was to close, remove and re-add each desk. Fixed in #14393.

## What stays in the boxes after a refusal?
- A refused "Add desk" or desk Edit opens the drawer again with the name and the ticked services (none ticked stays none); a refused "Add a number" opens its drawer with every box as typed (`&number=1`), the phone too, not its cleaned form. The way is the one of "Add place" (#22244): `assign_field_value()` before the redirect, read only on the screen that redirect opens.
- The toolbar's button always opens an empty drawer (`queue_place.js`), so nothing is left over after Cancel; a row's Edit shows the stored desk.
- A refused Set-up save draws the week's hours and the rows of days off as posted (`pg_waiting_place_typed_hours()`): the wrong ones are the ones to mend, and the row they stand in is the open one (`wrong` of `pg_waiting_place_input()`).
- On a phone the refused number's drawer is 60vh, not 80vh, so the reason stands above it.
- Symptom: the name and the choice were lost with a space for a name or no service ticked, and a wrong hour vanished while the error named it.

## Why is an uncovered service told, not refused?
- Architect (2026-12-08, #14342): "Open the queue" lists `desks` only when no desk serves a present service (`pg_waiting_place_missing()`, `walk-in-queue-places.md`). Refusing a place with one service uncovered would stop a place that works today.
- Not done: a new service ticked on every desk by itself (a desk set to one service would change unasked), hiding an uncovered service from the number page, a new API route.

Related: docs/memory/commerce/walk-in-queue-places.md, docs/memory/commerce/walk-in-queue-desk.md
