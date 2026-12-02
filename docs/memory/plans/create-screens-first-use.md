---
name: create-screens-first-use
description: Plan (owner 2026-12-01): what a first record meets on the calendar, forms, contacts, campaign and notes screens; five steps that share no file, CE1, FD1, CT1, CC1, NM1
priority: 6
---

## What is asked?
- Owner (2026-12-01, agent channel, after the first tour's plan `first-use-dead-ends.md`): "ilk tur güzeldi, devamını bekliyorum ara ara bu şekilde ilerle uzun zamandır atlanmış boşlukları hızlıca yakalamışsın".
- The second tour of dev.pinegrap.com added one record on each screen the first tour did not open, as a person does on the first day.

## What was seen?
- Calendars › All Calendars: a day of the grid is not a door, so an event is typed for today whatever day was looked at. A new event carries `*` before its name; only the Status filter's option "*Not Published" says what the mark means.
- Create Event: saved with no calendar ticked it comes back with "Please select at least one calendar."; the list has no required mark. The two date boxes run out of their cards. The notes box is labelled "Special Event Notes for display on any Calendar Event Pages".
- Forms: "Create" adds a submission by hand ("Add Submitted Form"); nothing on the screen starts a new form. Its picker offers the forms whose page is in the Recycle Bin (14 of 21 on dev).
- Contacts: "Create Contact" saves an empty form: a contact with no name, address or phone, told to integrations as a new contact. With no contact the list's range reads "January 1, 1970" to today and the table says only "No record found."
- Create Campaign: while no contact group has a subscriber, the administrator reads in a red box "You do not have access to any contact groups with subscribers."
- My Notes: a picture whose file went to the Recycle Bin is an empty frame with two buttons.

## Which rules stay?
- A new event starts unpublished, as a duplicated one does (`workflow/decisions-made-product-20.md`).
- The Forms screen's filter keeps the binned forms, last and marked: their submissions are still listed (`pg_submitted_form_list_labels()`).
- A Workspace task is cancelled from its status menu, never deleted.
- Dates and the clock follow Site Settings › General. The Turkish starter site is day/month and 24-hour; dev runs on the English starter, which is why it showed "12/1/2026 10:00 PM": no fault.

## Which steps?
- CE1 (M) the panel's calendar: a day opens Create Event on that day; the `*` is explained; the event form's required mark, date boxes and notes label. Opened on a sandbox.
- FD1 (M) the Forms screen: "Create" offers "New form" beside "Add a submission"; a submission is not added to a binned form. Opened on a sandbox.
- CT1 (M) Contacts: an empty contact is refused, on the form; the empty list offers its doors and never shows 1970. Opened on a sandbox.
- CC1 (S) Create Campaign: the recipients card says what is missing and where to add it. Opened on a sandbox.
- NM1 (S) a Workspace picture whose file is gone says so. Opened on a sandbox.

## Where is each step written?
- CE1 and FD1: `create-screens-first-use-steps.md`. CT1, CC1 and NM1: `create-screens-first-use-steps-2.md`.
- The five steps share no file with each other or with `first-use-dead-ends.md`, `product-name-field.md`, `site-units-setting.md`, `new-user-notice-link.md`, `file-bin-confirm-word.md`: any order, side by side.

## What waits for the owner?
- Nothing. Poll 16 (2026-12-01) said a contact added by hand starts opted out (`workflow/decisions-made-product-136.md`); that is a plan of its own, and CT1 leaves the switch as it is.

## Close-out
- The architect deletes this file and its two `-steps` files once the five steps have landed.

Related: docs/memory/plans/first-use-dead-ends.md, docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/contact-list-filters.md
