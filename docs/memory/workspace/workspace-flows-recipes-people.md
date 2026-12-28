---
name: workspace-flows-recipes-people
description: Ready setups of Customers, Reservations, Volunteers, By time and By hand: the eighteen there are, what was left out because the site sends it itself, why each start was taken
---

## Which are there?
- Customers: hot_call, welcome_back, credit_given, course_done, affiliate_look, consent_withdrawn. Reservations: booking_moved, after_visit, queue_missed, seat_reserved, big_group. Volunteers: volunteer_applied, shift_short, shift_taken. By time: weekly_report, monthly_task, daily_checkin. By hand: hand_task.
- `big_group` is the one that asks a value (from how many places a group is big).

## Which message is none, as the site sends it?
- "Your turn" by SMS: the queue sends a called notice for each call (`commerce/walk-in-queue-notices.md`).
- A moved booking's new time: `booking_rescheduled` goes by itself (`commerce/booking-mail-profiles.md`); `booking_moved` tells the person alone.
- A referral's reward: `pg_referral_mail_reward()`. An affiliate's application: the sign-up form's own e-mail.
- A volunteer who moves up from the waitlist or takes an offered place: `shift_taken` starts only when `how` is `sign_up`.
- Credit from a refund or a referral: `credit_given` starts only when `kind` is `manual`.

## Which had no start?
- A welcome to a new account: `user.created` is announced by the API alone and its record has no person to write to.
- A booking nobody came to: `booking.*` has no no-show event; `queue_missed` is about a queue number.

## Why does "Welcome a customer back" not start on customer.returned?
- That event is a hot contact's new visit, up to once a day: the customer would get an e-mail a day. It starts on `customer.rhythm_stage_changed` with the stage `won_back`, once an order; the e-mail is marketing.

## When do the booking and the consent ones start?
- `booking_tell` on `booking.confirmed` alone: `booking.created` also comes for a request the team has not answered, and `pg_booking_created()` announces both for one confirmed at once. A site whose own mail profile for a confirmed booking is on sends that too: the help line says the guest gets two (#22582).
- `consent_withdrawn` leaves out the sources signup, checkout and form: a box left empty there is kept as "refused" too, and the event does not say whether there was a yes before. A yes taken back in one of those places is missed.

## What do the clock's ones hold?
- `weekly_report` lists only counts every site has (open and overdue tasks, new forms): one of the store or the ERP would dim it elsewhere.
- `monthly_task` and `hand_task` leave the title empty, the reports and check-in the channel: the Summary marks it until it is given.

## Which values do their texts print?
- An event's moment and amount by its `_text` value ([[workspace-flows-trigger-values]]), never `start_at` or `amount`, which are UTC and minor units; a stored code by its `_text` too (`provider_text`). A value that may be empty has a word in its place: `{{trigger.place|…}}`. A task about a run without a record says who it is about in its own lines (`task()`'s `$about`, `queue_missed`).

Test: `tests/workspace_flow_recipes_people_test.php`.

Related: docs/memory/workspace/workspace-flows-recipe-format.md, docs/memory/workspace/workspace-flows-quick-setup.md
