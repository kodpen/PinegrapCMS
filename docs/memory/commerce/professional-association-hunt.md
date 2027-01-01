---
name: professional-association-hunt
description: Bug hunt of a professional association of 900 members (2027-01-01): an employer pays for twenty, the fee year, the register, the assembly, training, committees, the secretary's tools
module: order_access_sale
---

## What was walked?
- On a sandbox (starter site, offline payment, 31 December and 1 January on the site's clock, #24113): a member refused on 1 January, the renewal with the employer's name and address on the bill, a guest who renews, twenty fees in one counter sale, 900 members imported and again with changed rows, the warning job over 308 members.

## What was fixed?
- Twenty memberships in one line of Create Order gave the firm's contact twenty years and nobody else a day, unsaid. The line says it now, as the site's cart does (`order-access-sale.md`).
- The store API's cart did not say it either (message `access_adds_up`).

## What was tried and is right?
- On the day after the last day the members' page answers 403 with that day and the way to the account; My Account says the same. Before midnight of the site's zone the page is open.
- The bill carries the employer's name and address and the days go to the member who is signed in; with the box to save the details off, the member's contact stays as it was. The page opens at once.
- Import: 900 rows in 1.6 s, the same 900 updated in 2.2 s with a new employer, address and end date; zeros in front of the postcode, Cyrillic, Greek and Polish names kept; twenty colleagues of one address stay twenty contacts. A date in another order than the site's ("31.12.2027") skips its row, named by line.
- The warning job: 308 members in two seconds, an address with the same last day mailed once.
- A form that gives a membership refuses whoever is or was a member.

## What was only read?
- The same form saved for later, a refund or cancel beside other orders of the member, the merge's choice of the membership, subscriptions and the warning, linking and activating by member number, the group rules "membership expired" and "ends within", the flow box Find records over "Expiration Date" (a membership without an end has no date there and is not "before today").

## What was not walked again?
- The assembly and its votes (`designer/general-assembly-hunt.md`), register, credits and erasure (`core/professional-chamber-hunt.md`), dues and the last day (`association-dues-hunt.md`, `membership-one-year-hunt.md`), places for a firm's people (`safety-training-firm-hunt.md`), tickets at the door (`event-day-door-hunt.md`).
- Committee rooms (`workspace/workspace-guests-shared-hunt.md`), pages opened on a day (`designer/content-planned-ahead-hunt.md`), mails to several groups (`core/newsletter-hunt.md`).

## What was left?
- A member on file without an account who renews as a guest gets a second member number; the first stays listed as ended until staff merge the two; the merge keeps the first number (`core/contact-merge-member-id.md`).

## What does the software not have (no fault)?
- A membership that always ends on 31 December, half a fee from July, one order that names twenty members, a poll whose result waits for the close, a yearly list of training hours from events.
- The Site API and an assistant read a contact's member number, not its end date: "who has not paid" is answered through a contact group filled by the rule "membership expired".

Related: docs/memory/commerce/membership-by-member-number.md, docs/memory/core/one-pays-another-comes-hunt.md
