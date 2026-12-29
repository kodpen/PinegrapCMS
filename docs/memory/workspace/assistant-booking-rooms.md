---
name: assistant-booking-rooms
description: The assistants read rooms and devices of bookings and a service's needs, and propose changes to them as cards: kinds booking_room and booking_needs, their lines, who applies, always asked
module: booking_resources
---

## What do the assistants read?
- Pinegrap AI: `read_module` kinds `booking_rooms`, `booking_room_day` (`of_id` the room, `from` the day; times in the site's zone), `booking_services` (with needs), and `bookings` with `of_id` a room. Claude: the same GET routes (`api/api-booking-resources.md`).
- `search_records` finds `booking_room` and `booking_needs` and marks their ids, for people who may open Site Settings.

## What do they propose?
- `includes/workspace/ai_booking_room_kinds.php`. `booking_room` (create, update): the fields of the route, `days_out_of_use` as lines "2027-03-02", "2027-03-02 to 2027-03-05", "2027-03-02 open 09:00-12:00" (closed but for those hours), and `closed_hours`.
- `booking_needs` (update; the id is the service's): a line a need, "1 or 2" for one of the two. A comma parts lines in a `lines` field, so it cannot part the ids. The card shows names, "Room 1 or Room 2 + Laser".
- Checked and written by the routes' functions, a refusal caught by `ws_ai_setting_call()`, so Settings, the API and a card refuse in the same words.

## How does an assistant close a room for some hours?
- With `closed_hours`, "2027-01-05 09:00-12:00" a line (without hours the whole day). `ws_ai_br_sent()` takes them out of the days the room has, or of the list sent beside them, before the proposal is kept: the change holds `days_out_of_use` alone, and so do the stale check and Undo. The stale check leaves out the days gone by since the proposal (`ws_ai_br_days_since()`, #22704).
- Why (#21932): days out of use keep the hours a room can still be booked in. Told "closed 09:00-12:00", the model wrote those there, the card repeated them without a word, and the room was open in the maintenance alone.
- Hours in `days_out_of_use` without the word "open" are refused, with a sentence that names both fields. A line stored bare before that still reads as open.
- The card, its before and after, and the decision say it in words (`ws_ai_br_days_text()`): "5 January 2027: open only 09:00-12:00", "closed all day", in the site's date order and clock.
- A room stored the wrong way round cannot be told from a right one: nothing is rewritten.

## Who applies one?
- Roles 0 to 2, and always by hand: every field is tier 3, `ask_always`, class `asks` of the leave. A channel's reader who may not open Settings reads the kind and number in the decision, no values.
- A room or needs changed since the proposal make the card out of date: the whole list is what it is compared with.

## What was met on the way?
- The propose tool stood at its 4,096 bytes with two more kinds: `ws_api_change_kinds_text()` joins the kinds with a comma and no space.
- `ws_change_record()` asks `ws_ai_br_record()` for both kinds: only the two files of `commerce/booking-resources-model.md` name the tables.

Related: docs/memory/api/api-booking-resources.md, docs/memory/workspace/assistant-booking-move.md, docs/memory/workspace/pinegrap-ai-agenda-writes.md
