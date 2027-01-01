---
name: privacy-rule-newsletter-member
description: Passive contacts rule and marketing consent: a consent in force keeps the person, in a list or in none; a name in a list or an unasked opt_in does not; what ends it, the card's count
module: privacy_still_running
---

## Does the passive contacts rule take somebody who only reads the newsletter?
- Architect (2027-01-01): a marketing consent in force keeps the person, however old it is, also in no contact group. When it is withdrawn or ends, the next pass takes them (#24282). Before, a reader who never bought went after the period.
- Nothing else of the newsletter keeps anybody: not a name in a list, and not `contacts.opt_in` = 1 alone, which is the column's default on contacts nobody asked.

## What is a consent in force?
- `pg_privacy_running_consent()`, skip reason `consent`. By e-mail, all of these, asked of the mailing's own functions:
  - opted in, and either on a mailing list not left (`pg_email_campaign_opt_in_condition()`) or the person's last recorded answer is a yes;
  - İYS holds no refusal, and mail to the address is not stopped by a bounce or a complaint.
- By SMS: the last recorded answer is a yes and `pg_sms_marketing_refusal()` says nothing.
- A confirmation that waits neither gives nor ends one. A deleted list ends a membership without a yes of its own.

## Why does somebody who leaves go at the next pass and not a period later?
- Leaving writes a line in the consent log and the preferences page stamps the contact; both counted as activity. `pg_privacy_consent_end_sql()`: a refusal from `unsubscribe`, `iys`, `complaint` or `message` is no activity; `pg_privacy_consent_left_sql()`: a contact stamped at most 60 seconds before such a line is a candidate.
- A no at a sign-up, a checkout or in the account, or typed by staff, still counts: they or the team did something that day.

## What does the card say?
- "Kept in all for a newsletter or marketing consent in force", over all the rule looks at; "at least" when 5 seconds were not enough (10,000 people take 4.9 s).

Tests: `tests/privacy_still_running_test.php`.

Related: docs/memory/core/privacy-still-running.md, docs/memory/core/email-preferences-list-tick.md
