---
name: access-ending-mails
description: "Access Ends Soon" campaign profile action (access_ending): the e-mail before the last day of folder access an order gave, who gets it, when, once per end date, its fields and link
---

## Which mail tells a buyer that bought access ends?
- The campaign profile action `access_ending`, "Access Ends Soon" (Campaign Profiles). No enabled profile, no mail: it is off until a person makes one. Before it nothing read `aclfolder.expiration_date` to tell anybody; `membership_job.php` warns of memberships only.
- Architect (2026-12-24): one more automatic e-mail, a notice about what the person bought (transactional), so it goes to every buyer; a text with an offer in it is to be marked commercial.

## How many days before does it go?
- The profile's own length and unit, counted back from the end of the last day. Two profiles with 14 and 3 days send two mails.

## Who gets it?
- The account whose folder row a purchase wrote: a view right with an end date, and an order of that account that sold the folder. An edit right, a row staff gave, a disabled account, and an account whose active subscription renews that access get none.

## How does it go once, with no column for a mark?
- As the store credit notice (`store-credit-mails.md`): the pass time in `config_text`, claimed before anything is sent. A renewal moves the end date, so its own moment comes later and it is told anew.
