---
name: decisions-made-schema-96
description: Decisions made, schema part 96 (2026-12-24): the action of campaign profiles and campaigns becomes plain text (poll 468); what was built, and what else reads the type of such a column
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Built by PR #19636.

## May the action of a campaign profile and of a campaign become plain text? (owner, 2026-12-24, agent channel poll 468)
- Owner (2026-12-24): "Çevrilsin ve kural olsun".
- What the poll said: both columns become VARCHAR(40) once, the stored profiles and campaigns stay. The rule for other ENUM columns the code checks, and when the architect says yes, is in part 95 (PR #19707).

## What was built for the two action columns?
- `email_campaign_profiles.action` VARCHAR(40) NOT NULL DEFAULT 'calendar_event_reserved' and `email_campaigns.action` VARCHAR(40) NOT NULL DEFAULT '', with their collation and the index `action`. Step `upgrade_2026_11_0_campaign_action_text()`; no row is written.
- The list: `pg_email_campaign_profile_actions()` (`includes/forms/email_campaign_profile_form.php`). The import and the API had two equal copies of it and now share it. The form had none: MySQL turned an unknown action into '', plain text would keep it, so the form now refuses it as "Action is required".
- A campaign's action is copied from its profile, or is `gift_card_ordered`, written by the order; a duplicated profile copies its source.
- No query sorts by `action` or compares it as a number; every one compares it with a name.

## What else reads the type of a column that turns from ENUM to text?
- The earlier steps that add a value to the ENUM. The whole list runs again on an open version: they would read no values from the text column and make an ENUM of their own value alone, and every other stored action would become ''. The nine ask `upgrade_2026_11_0_action_is_enum()` first.
- Code that looks for a value in the type to know whether the upgrade ran: `pg_email_campaign_profile_group_action_ready()` and `pg_credit_mail_ready()` would have answered "not yet" for good and hidden their actions. Both take `varchar(` as a yes.
- Search for both, `install_column_info` and `SHOW COLUMNS … Type`, before the next such change.

## How do I add a campaign action now?
- Add it to `pg_email_campaign_profile_actions()` or one of the lists it joins; no migration step. At most 40 characters.

Related: docs/memory/workflow/decisions-made-schema-97.md, docs/memory/commerce/store-credit-mails.md
