---
name: audiences-did-not
description: Contact group rules that ask who did not do something (Sent a form: no, Has bought: no) leave out every contact with the address of one who did; why, which rules, what still reads one contact
module: audiences
---

## Who does "did not" leave out?
- Every contact with the e-mail address of a contact who did it, not only that contact: `pg_audience_sql_did()` (`includes/fn/audiences.php`), as a campaign's excluded group works by address. A contact without an address is judged alone.
- Rules: "Sent a form" no, "Has bought" no, "Bought a product" and "Bought from a product group" no, "Last order" not within the days, and the "no" side of the rules about bookings (`commerce/booking-group-rules.md`).

## Why?
- A visitor who is not signed in gets a contact of their own with each form and each order. The group "in the fair's group, did not send the form" kept the imported contact of somebody who had answered, so the follow-up asked them again (#19087).
- Two people who share an address are one inbox: neither is asked again once one of them answered.

## What still reads the one contact?
- "Yes" of the same rules, "Number of orders", "Total spent", "Asked for a return", "Visited the site", the interest and survey rules, and "Contact group is not in".

## Tests?
- `tests/audiences_did_not_by_address_test.php` (runs the SQL on sample rows), `tests/audiences_rules_test.php`.

Related: docs/memory/core/audiences-rules.md, docs/memory/ui/email-campaign-recipients-by-purpose.md
