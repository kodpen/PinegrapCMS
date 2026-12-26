---
name: api-contact-group-rules
description: The rules of a contact group filled by rules on the Site API: by_rule and rules on create and update, rules in the read from the manager role up, matching_contacts of a dry run, what is refused
module: audiences
---

## How are a group's rules read?
- `GET /contact-groups` and `/contact-groups/{id}` answer `rules` beside `by_rule`: `{match, conditions}`, the stored shape after `pg_audience_rules_clean()`. Null when there is none, and for an account with the user role: rules tell of orders, consents and visits, and the group screen shows that role no rules either.
- A hand group that was once filled by rules still answers the rules it keeps.

## How are they written?
- `by_rule` (the switch "Fill this group by rules") and `rules` on `POST /contact-groups` and `POST` or `PATCH /contact-groups/{id}`, scope `contact_groups:write`. What is not sent stays: `by_rule` false keeps the rules, `rules` alone does not turn the switch on.
- `existing_members` (`keep`, `remove`, `to_rule`) is the screen's choice for the members put in before the switch; it counts only when `by_rule` turns on.
- An account with the user role gets 403, as the rules card is not drawn for it.
- A dry run answers `matching_contacts`, the figure of "Contacts that match" (`pg_audience_count()`).

## Which checks run?
- The screen's own, moved out of `edit_contact_group.php` into `pg_audience_save_refusals()`: no condition, a condition of the shop added while the shop is off, one about bookings added while the site has no booking and no service switched on, a rule that reaches the group itself. The write is `pg_audience_save()` for both. A new writer uses these two, never its own UPDATE.
- One check more on the API, `pg_audience_rules_lost()`: `pg_audience_rules_clean()` leaves out a condition it cannot read or cuts a long text, which would select other contacts than the caller asked for. The API answers 422 with the place (`conditions[1].conditions[0]`); the editor never sends such a condition.

## What is not there yet?
- Pinegrap AI changes a group's name, description and subscription (`propose_change:contact_group`), not its rules: its card shows single values, and a rule set needs its conditions written out in words before a person approves it.
