---
name: campaign-profile-event-end
description: A campaign profile of a reserved calendar event can count from the event's end (schedule_base calendar_event_end_time): all-day, series, no end, a moved end, and what becomes a flow
module: calendar_event_changed, email_campaign_schedule
---

## Can a profile count from the event's end?
- Yes, one more base beside the reservation and the event's start: "1 day after" a five-day tour goes out the day after its last day. `email_campaign_profiles.schedule_base` becomes plain text for it, and only "at the end" can become a flow.
