---
name: assistant-booking-rooms
description: The assistants read rooms and devices of bookings and a service's needs, and propose changes to them as cards: kinds booking_room and booking_needs, their lines, who applies, always asked
module: booking_resources
---

## What do the assistants read?
- Pinegrap AI: `read_module` kinds `booking_rooms`, `booking_room_day` (`of_id` the room, `from` the day; times in the site's zone), `booking_services` (with needs), and `bookings` with `of_id` a room. Claude: the same GET routes (`api/api-booking-resources.md`).
- `search_records` finds `booking_room` and `booking_needs` and marks their ids, for people who may open Site Settings.

## What do they propose?
- `includes/workspace/ai_booking_room_kinds.php`. `booking_room` (create, update): the fields of the route, `days_out_of_use` as lines "2027-03-02", "2027-03-02 to 2027-03-05", "2027-03-02 09:00-12:00" (in use for those hours alone).
- `booking_needs` (update; the id is the service's): a line a need, "1 or 2" for one of the two. A comma parts lines in a `lines` field, so it cannot part the ids. The card shows names, "Room 1 or Room 2 + Laser".
- Checked and written by the routes' functions, a refusal caught by `ws_ai_setting_call()`, so Settings, the API and a card refuse in the same words.

## Who applies one?
- Roles 0 to 2, and always by hand: every field is tier 3, `ask_always`, class `asks` of the leave. A channel's reader who may not open Settings reads the kind and number in the decision, no values.
- A room or needs changed since the proposal make the card out of date: the whole list is what it is compared with.

## What was met on the way?
- The propose tool stood at its 4,096 bytes with two more kinds: `ws_api_change_kinds_text()` joins the kinds with a comma and no space.
- `ws_change_record()` asks `ws_ai_br_record()` for both kinds: only the two files of `commerce/booking-resources-model.md` name the tables.

Related: docs/memory/api/api-booking-resources.md, docs/memory/workspace/assistant-booking-move.md, docs/memory/workspace/pinegrap-ai-agenda-writes.md
