---
name: booking-settings-rooms-rows
description: Settings › Bookings, the Rooms and equipment row: rooms and devices edited in drawers, the part Needs of a service's drawer, what the save refuses, one shared set of boxes, figures with 200 rooms
module: booking_resources, booking_resource_settings
---

## How is a room or device shown and edited?
- One list row each under "Rooms and equipment", after Staff, edited in a drawer as a service is: Name, Can be booked, "Name it to the customer", "Days out of use"; Move up and Move down, as a booking takes the first free one in this order. Switched off, never deleted (`plans/booking-resources.md`).
- Days out of use are a staff member's exception rows: the same boxes (`$booking_exceptions_part` in `bookings.php`) and parser (`pg_booking_settings_exceptions_from_rows()`).
- Drawn by `includes/settings/bookings_resources.php`; checks and writers in `includes/fn/booking_resource_settings.php`, which only the pane and its save load.
- Before the three tables exist (`pg_booking_resources_ready()`, younger than the booking tables) the row holds the upgrade note, a service has no Needs and the save skips both.

## How is it said what a service needs?
- "Needs" in the service's drawer, under the length: rows, each a multi-select "One of", and "Add a need". One resource in a row is a fixed need. Without any resource it is one sentence with a link to the row above.
- A switched-off resource stays where it was chosen, marked "(switched off)", and is not offered elsewhere. A service with a need no switched-on resource meets gets a warning line in its list row (`pg_booking_needs_unmet()`).

## What does the save refuse?
- Before any write, in the drawer of the box: a resource without a name or with another's name (case ignored; twins stored earlier refuse nothing until renamed), a bad day row, a need with nothing chosen, one resource in two needs of a service (the key is `(service_id, resource_id)`), an id that is no resource, too many needs.
- Unchanged resources, needs and services are not written (`pg_booking_settings_services_to_write()`): each save posts every service. Before, 60 unchanged services were 120 UPDATEs.

## Why are the drawers empty until opened?
- A stored room's drawer holds its values as JSON; the boxes are drawn once (`data-pg-booking-resource-boxes`) and copied in at the first opening, so an unopened room posts nothing. Needs wait in a `<template>`; the options stand once and are copied into each select.
- On the settings page a drawer typed in before a refused save is drawn in full, for its boxes to be filled again by name.
- Measured (2026-12-26, sandbox): 1 room and 1 service: 149 queries, 54 ms, 101 KB; 200 rooms and 60 services with three needs each: 149 queries, 79 ms, 1.8 MB before compression (3.5 MB with the boxes in every drawer).

## Where does a message under a multi-select go?
- `pgPutFeedback()` puts it right after the native select, above the box drawn over it; `data-pg-feedback-in="<id>"` on the select names the place under the box.

Related: docs/memory/ui/booking-settings.md, docs/memory/commerce/booking-resources-model.md
