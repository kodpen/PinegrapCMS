---
name: booking-move-hunt
description: Bug hunt of a booking that staff move or hand to a colleague (2026-12-28), from the panel, the API, MCP and an assistant's card: what it fixed, read clean and left
module: booking_move
---

## What was the area?
- "Move or hand over" on Edit Booking, `POST /bookings/{id}/move`, its MCP tool and the assistant's card: the new time, the colleague, what the customer reads, the reminders, the calendars, the events and the reports after it.

Related: docs/memory/commerce/booking-move.md, docs/memory/api/api-booking-move.md, docs/memory/workspace/assistant-booking-move.md
