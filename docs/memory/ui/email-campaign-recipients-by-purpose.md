---
name: email-campaign-recipients-by-purpose
description: Create Campaign picks recipients by purpose; transactional skips opt-in, the group list shows both counts
module: email_campaign_recipients
---

## Who does a new campaign go to?
- `add_email_campaign.php` builds each included group's query with `pg_email_campaign_recipient_query($purpose, $subscription_group)` (`includes/fn/email_campaign_recipients.php`).
- Commercial: `contacts.opt_in = 1` and, for a subscription group, the group's `opt_in` row is 1 or missing. Transactional: every contact of the group with a non-empty address. Only an exact `transactional` skips opt-in; any other value is treated as commercial.
- Excluded groups and the entered address are unchanged. A group filled by rules is picked again at the send, by the purpose the campaign has then (`core/email-campaign-pick-at-send.md`).

## Why?
- Owner decision for #5441 (`workflow/decisions-made-product-20.md`): a relationship notice must reach every customer, as the purpose label and the automatic profiles (`includes/fn/mail.php`) already do. Before #6413 Create filtered on opt-in for every purpose.

## What does the group list show?
- One query for all groups (`pg_email_campaign_group_counts()`, [[contact-groups-counted-together]]) counts addresses (`total`) and those the commercial rule takes (`opted_in`); an address two contacts hold counts once, as it gets one e-mail (a second newsletter sign-up makes a second contact).
- `pg_email_campaign_group_label()` prints "Orders (23, opted in 3)", or "News (5)" when the two counts are equal, so a change of purpose needs no reload. A group is listed when `total > 0`.
- With no group listed the card shows a plain note, not a red box: `pg_email_campaign_recipients_note()` picks the case from the site's groups, the groups the person reaches (`validate_contact_group_access()`) and the listed ones.
- No group on the site: "There is no contact group yet." with "Create Contact Group" for role < 3. Groups but none reached: "You have no contact group to send to. Ask an administrator."
- Reached groups but no address: "No contact group has a contact with an e-mail address yet." with "Create Contact" and "Import" when `validate_contacts_access($user, true)`.
- Under each note: "You can still send the message to the address below."; the also-send-to box stays (CC1, plan create-screens-first-use). Before it the red "You do not have access to any contact groups with subscribers." showed in all three cases.
- The card is headed "Recipients" and the from card "Sender", on Create and Edit Campaign (`pg_email_campaign_from_card()`).
- The purpose card's transactional help warns: real transaction and relationship notices only; promotional text is sent as commercial.

## What stays per purpose at sending?
- The bounce block applies to every purpose (`mail-deliverability.md`); the İYS refusal and the unsubscribe footer stay commercial-only (`send_email_campaign.php`, `email_campaign_job.php`).
- Tests: `tests/email_campaign_recipients_test.php` (the note's three cases and a listed group). `db_q_campaigns_visitor_report_test.php` skips the builder calls in its placeholder count.
