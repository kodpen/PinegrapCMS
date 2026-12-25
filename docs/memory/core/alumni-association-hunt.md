---
name: alumni-association-hunt
description: Bug hunt along a school's alumni association: the old list, members' pages, year groups, reunion tickets, a member who dies, an erasure; what was fixed, what read clean, what was left
---

## What was walked?
- On a sandbox (English, GB; Social, then Forum template): the import of 4,000 names, sign-up, two members with one name, topics, People search, a member's account closed after a death, an erasure, a list's feed and sitemap. PR #20588.
- Read in the code only: the reunion's tickets and door list, the ask-once campaign, the import's consent.

## What was fixed?
- Two members who share a name shared one page on the Social and Forum templates: each saw the other's posts under their own. The page's address now carries the member's id beside the name (`?member=<name>&member_id=<id>`), and a list filter can compare `submitter_user_id` ("Submitter User ID" in the designer, never printed). An installed design keeps its pages; a new install has the change.
- A ticket's name was taken from a field such as "Table name" or "Maiden name": `PG_EVENT_TICKET_OTHER_NAME_PATTERN` leaves those out (`event-ticket-guest-name.md`).
- A list's feed and sitemap follow the list's newest-record setting (`form-list-one-per-submitter.md`).

## What read clean?
- The import: 4,028 rows in 6 seconds, nobody opted in, duplicates and columns not read are named.
- A person from the old list who registers gets a second contact with the same address: by design, the office merges them, and the group set by hand stays on the first.
- People search by year, with accents, capitals and an apostrophe finds the right cards.
- The ask-once path: a transactional campaign reaches contacts nobody asked, and any answer clears the mark.
- A closed account: no sign-in, no e-mails, its page as the office left it. An erasure leaves the namesake's records alone.

## What was left?
- A board vote on a form has no "one answer per member" rule: the newest-record setting of a list shows one each, the count of all records stays with the office.
- A People search in quotation marks finds nothing; the words alone do.
- Not walked: buying a reunion place on a sandbox, the office's approval of a sign-up, the recount, the handing over to a new board (hunts of memberships, conferences and rights read them).

Related: docs/memory/commerce/association-dues-hunt.md, docs/memory/core/member-registration-hunt.md, docs/memory/core/contact-merge-hunt.md
