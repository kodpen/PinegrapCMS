---
name: campaign-profile-start-by-action
description: A new campaign profile starts as a notice (at once, Transactional) or a follow-up (1 day after, Commercial) by its action (#20193); the Site health hint Late Notices lists old ones
module: campaign_profile_start
---

## What does a new campaign profile start with?
- A notice tells a person of something that happened to their own order, visit or payment: 0 days, Transactional. A follow-up: 1 day after the action, Commercial. Before #20242 every action started as a follow-up, so a booking confirmation made by hand went a day late and only to opted-in contacts.
- `pg_campaign_profile_kinds()` names each action; `tests/campaign_profile_start_test.php` is red while an action of `pg_email_campaign_profile_actions()` has no line there.
- Notices: `booking_*`, `calendar_event_reserved`, `order_shipped`, `order_delivered`, `subscription_*`, `credit_*`, `access_ending`. Follow-ups: `order_completed` and `product_ordered` (the checkout mails its own receipt), `custom_form_submitted` (the form mails its own answer), `order_abandoned`, `order_review_request`, `email_campaign_sent`, `contact_group_joined`.
- A notice counted from another moment starts at 1 day, still Transactional: `access_ending` (before the last day) and a reservation counted "before" or from the event's start. 0 would arrive as that moment does.

## Which ways of making a profile use it?
- Create Campaign Profile (the form's `data-pg-profile-starts`, read by `pg_campaign_profile_starts` in `backend.src.js`), `POST /campaigns/profiles` and Import Campaign Profiles, for what the caller or the file leaves out. A value that is given is kept.
- On Create, picking another action moves the delay and the purpose, each only until a person sets it; after a refused save a value that is not its action's start counts as set. Edit Campaign Profile has no such data, so nothing moves there.
- Not through it: Duplicate copies its source; the design template's "Booking Confirmed" and a new site's "Order Shipped" bring their own values, immediate and Transactional; a flow made of a profile keeps the profile's delay and purpose.

## What about profiles made before?
- No step changes them: what is stored is what is sent. Site health shows the grey tile "Late Notices" with a link to each switched-on notice that still has 1 day and Commercial (`pg_campaign_profile_late_status()`), up to 20 named. A length or purpose somebody chose is not listed. Saving, deleting or importing a profile drops the kept answer.

## Where else is a late booking mail said?
- Settings › Bookings › Messages: `ui/booking-settings-messages.md`. The booking widget's last words speak of an e-mail only when it goes out now: `designer/booking-widget-confirm.md`.

Related: docs/memory/core/campaign-profile-overview.md, docs/memory/api/api-campaign-profiles.md, docs/memory/platform/system-status-check-rules.md
