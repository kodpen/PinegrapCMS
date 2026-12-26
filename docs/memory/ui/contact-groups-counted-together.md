---
name: contact-groups-counted-together
description: Contacts and Create Campaign count the contacts of all their groups in one grouped read: what each count holds, its speed with 60 groups and with 30,000 contacts
module: contact_list, email_campaign_recipients
---

## How are the groups of Contacts and Create Campaign counted?
- In one grouped read for the groups the person reaches, not one read a group (PR #20937).
- Contacts: `pg_contact_group_counts($ids)` (`includes/fn/contact_list.php`). `view_contacts.php` reads it once and hands it to the Organize Selected dialog (`pg_contact_list_organize_groups($user, $counts)`) and to the group picker or the advanced filters' boxes.
- Create Campaign: `pg_email_campaign_group_counts($ids)` (`includes/fn/email_campaign_recipients.php`) gives `total` and `opted_in` ([[email-campaign-recipients-by-purpose]]).
- `get_number_of_contacts()` (`forms.php`) stays for one group; Contacts asks it for the "[None]" line alone, which is no group but the contacts without a membership.

## What does each number hold?
- Contacts: the memberships whose contact still exists, whatever filled them (hand, form, product, rule), with or without an address, opted in or out. A contact in a group twice counts twice.
- Create Campaign: addresses, each once in any letter case.
- The Members column of Contact Groups, Edit Contact Group and the answer of Refresh now read `pg_contact_group_counts()` too (#21537). They counted the bare membership rows: a row whose contact is gone showed as a member and kept the group's Delete button off, with nobody to remove. Every door that deletes a contact deletes its rows; the count was the fault, and old rows are left in the table.
- Contact Groups passes `$whole_site` for the roles that reach every group: the rows are counted from their index and those whose contact is gone taken off, 0.14 s against 0.38 for the join with 300,000 rows (MySQL 8: 0.22 and 0.48). For a few groups the join is faster, so Contacts and a User's list keep it.
- With 100,000 memberships Contact Groups opens in 0.10 s on MariaDB and 0.14 s on MySQL 8, with the bare count 0.03 and 0.05. The rest is the check that each contact exists; no form of the query tried was without it.

## Why is the read written from the memberships?
- `contacts_contact_groups_xref LEFT JOIN contacts`: 0.16 s for 10 groups of 30,000 contacts (300,000 rows). With `INNER JOIN` MariaDB starts from `contacts` and takes 0.40 s; one group alone was 0.10 s, asked 20 times a page.
- Create Campaign joins `opt_in` only where `contact_groups.email_subscription = 1`; elsewhere the joined row is NULL and the commercial condition falls back to `contacts.opt_in`. So one condition serves both kinds of group.

## What did it change?
- Sandbox (PHP 8.3, MariaDB 10.11), queries / CPU ms / time ms, third opening. "User" is role 3 who reaches half of the groups; "large" is 30,000 contacts, each in all 10 groups.

| Screen | 1 group | 60 groups | large |
|---|---|---|---|
| Contacts, before | 49 / 16 / 22 | 152 / 28 / 103 | 66 / 27 / 2,464 |
| Contacts, after | 48 / 16 / 22 | 48 / 24 / 53 | 48 / 24 / 899 |
| Contacts, User, before | 51 / 11 / 17 | 317 / 28 / 105 | 93 / 24 / 2,055 |
| Contacts, User, after | 50 / 10 / 16 | 271 / 27 / 88 | 84 / 24 / 1,242 |
| Create Campaign, before | 40 / 9 / 14 | 99 / 13 / 77 | 49 / 13 / 3,279 |
| Create Campaign, after | 40 / 9 / 15 | 40 / 10 / 66 | 40 / 11 / 1,119 |
| Create Campaign, User, before | 38 / 7 / 12 | 127 / 10 / 51 | 52 / 8 / 1,904 |
| Create Campaign, User, after | 38 / 7 / 13 | 97 / 8 / 46 | 47 / 7 / 736 |

## Is anything still a query a group?
- No. A User's rights were, also in the table above; they are one read since ([[contact-group-rights-read-once]]): 48 queries on Contacts and 40 on Create Campaign with 60 groups.

## Tests?
- `tests/contact_group_counts_test.php`: both reads against the one-group function and a campaign's recipient query, over a group of each kind, and the number of reads with 68 groups.
