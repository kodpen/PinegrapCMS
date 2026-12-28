---
name: booking-room-closed-left
description: A room or device closed or switched off names the bookings left in it: in Settings, in the API's answer (warnings, dry run too), on the assistant's change card and once it is written
module: booking_resource_settings
---

## Who is told that a closed room still holds bookings?
- Whoever closes it, by one sentence: "Bookings already made in Room 1 for a time it can no longer be used: 2. They still stand and the customers were told nothing: look at them in Bookings." It is made by `pg_booking_resources_left_warnings()` alone.
- Settings › Bookings: after the save.
- `POST` and `PATCH /bookings/resources/{id}` (MCP too): `warnings` beside the room, and in `detail` of a dry run. The key is there only when there is something to say (`api_booking_room_left()`, `BookingResourceChanged`).
- The change card of `booking_room`: on the card while it waits, and to who applied it. A change that is written without a card tells it then (`told` of `ws_ai_br_write()`).

## Which bookings are counted?
- Requested and confirmed ones that are not over: all of them when it is switched off, else those that meet a time it was not closed at before (`pg_booking_resource_left_in()`). A new name, or a room that was off already, says nothing.
- The count is made against the row before the write.

## Where does the card get it?
- `ws_booking_move_warning()` (`includes/workspace/change_booking_move.php`), which every waiting card asks, hands a room to `ws_ai_br_left()`. The row of kinds in `ws_changes_map()` has no branch for it.

## What did it fix?
- The rest of PR #22441: a room closed over the API or by the assistant said nothing of the bookings in it. Tests: `tests/api_booking_rooms_test.php` (over a database, REST and MCP), `tests/workspace_ai_booking_rooms_test.php`.

Related: docs/memory/commerce/booking-rooms-hunt.md, docs/memory/commerce/booking-resources-taken.md
