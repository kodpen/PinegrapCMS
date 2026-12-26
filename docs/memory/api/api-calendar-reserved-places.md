---
name: api-calendar-reserved-places
description: External API, reserved_places: how many places of a calendar event are reserved, answered by its deletes and by a change that moves it, dry runs too
module: calendar_event_changed
---

## How does an API client hear that a deleted event had people on it?
- By `reserved_places` in the answer, sent whether or not `notify_reserved` is. It is the count the event screen's Delete question shows.
