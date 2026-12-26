---
name: event-check-in-member
description: Ticket check-in finds a member by the whole member number: the card with the name, the membership's state and its end; several contacts of one number; what it never shows
module: event_check_in_member
---

## What does the door say to a member number?
- The guest search of `event_check_in.php` also reads the typed text as a member number (`pg_check_in_member_asked()`). The guests found stay first; the member's card stands under the list, whichever filter is on.
- A membership sold in the shop takes its order's number as member number, so "5001" may find a guest by order number and a member: both are shown.
- The card holds the name, the state (Active, Ended) and the end: "Valid until", "No end date", or "Ended on" in the danger colour. Nothing else of the contact is read; one without a name shows its company, else "No name", never the e-mail address (`pg_contact_heading_name()` on a row without it).
- It has no button and checks nobody in: a member's entry is a ticket.
- Whether it has ended is `pg_membership_ended()` on the site's date (`membership-expired-activation.md`): the last day still counts, no date is no end.

## Is there a limit?
- The door limits how many member numbers one account looks up in an hour. (`PG_CHECK_IN_MEMBER_HOUR`, `pg_check_in_member_asked()`)

## Which numbers are found?
- Only a typed text with a digit in it is read as a member number; a name is a guest search alone.
- The whole number, compared by the column's collation as sign-in and renewals do: letter case does not count, a part finds nothing. `contacts.member_id` has an index.
- `member_id <> ''` stays in the statement: the collation reads a zero-width space as the empty text, which on 60,000 contacts matched the 20,000 without a member number (measured 2026-12-25).

## What when several contacts hold the number?
- `contacts.member_id` has no unique key, and a family may share one. Up to five are named, each with their own end, under "Several contacts hold this member number."
- More than five: nobody is named and the card says so, or one search would list a group.

## How is it answered?
- As `member` in the answer to the `list` request, on its first page only: `title`, `note`, `rows` of `name`, `pill`, `tone`, `end`, `ended`; null when nobody holds the number. It is no part of the ticket's answer (`text`, `ticket`, `row`).
- The gate is the door's own (`event-tickets-check-in.md`).
- One query more a search; with 60,000 contacts under 1 ms, the whole request about 16 ms.

## What does it not do?
- The camera and "Ticket code" do not find a member: the script cuts what it reads to a ticket's twelve letters, so a longer member number would arrive as a part of itself.

Tests: `tests/event_check_in_member_test.php`.

Related: docs/memory/commerce/event-check-in-list.md, docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/membership-expired-activation.md
