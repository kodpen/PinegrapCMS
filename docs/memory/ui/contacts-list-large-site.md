---
name: contacts-list-large-site
description: Contacts (view_contacts.php) with several hundred thousand contacts: groups and customers as sets of ids, a batch read in two steps ('joins' of the list table driver), the date range, the figures
module: contact_list, list_table
---

## How does the list read a batch?
- In two reads (`pg_list_table_joined_page()`): the ids and sort values of 100 contacts, joined only to the tables the condition and the order name, then the whole rows of those ids. In one read the server joined, grouped and sorted every contact with all its columns to keep 100.
- A list asks for it with `joins` (alias => LEFT JOIN that only adds columns) in its `pg_list_table_source()`; a list without it is read as before. `from` alone must repeat no record.
- The count reads only the joins its condition names, and is left out when the first batch holds the whole list.

## Why is a group a set of ids and not a join?
- `pg_contact_list_groups_sql()`: `contacts.id IN (SELECT contact_id …)`, [None] is `NOT IN`. Joined, a contact had a row per group; My Customers, joined to orders, a row per order (37 s on MariaDB with 500,000 orders).
- With an advanced filter box typed, and in the member, affiliate and hot views, each contact left is asked for its own groups: the servers cannot tell how few are left and built the whole set first.
- Sorted by anything but Last Modified, a set condition is grouped by id (`index_sort`): else the servers sort the whole table before they look at the set.
- The search looks for user names and group names in subqueries read once (the `in` column of `pg_list_search_where()`). Before, the group names were one `GROUP_CONCAT` per contact and per spelling of the word: 14 s.

## Why does the date range say `contacts.timestamp + 0`?
- The default range holds every contact (`pg_contact_list_prepare()` answers whether it does). The servers guess such a range at half the table; MariaDB then read 400,000 rows one by one through the `timestamp` index: sorting by name 966 ms, without it 116 ms. A picked, narrower range keeps the index.

## What did it change?
- Time of the page in ms, 400,000 contacts, 720,000 memberships in 41 groups, 60,000 users, 500,000 orders; before (with #20937) and after. "User" is role 3 with half of the groups.

| | MariaDB 10.11.14 | MySQL 8.4.6 |
|---|---|---|
| First page | 7,011 / 1,438 | 4,649 / 1,709 |
| First page, User | 8,992 / 1,197 | 7,481 / 2,032 |
| Sorted by last name | 7,036 / 1,416 | 4,773 / 1,872 |
| Next page | 5,031 / 124 | 1,988 / 125 |
| My Customers | 36,975 / 1,985 | 10,063 / 2,457 |
| Advanced filters, 10 groups and [None] | 9,696 / 2,763 | 6,305 / 3,533 |
| Advanced filters, a company typed | 2,392 / 1,869 | 1,871 / 1,727 |
| Search, a name | 3,800 / 1,864 | 3,187 / 2,186 |
| Search, a name, groups shown | 15,269 / 1,878 | 14,131 / 2,189 |
| Search, one e-mail | 3,174 / 356 | 1,641 / 394 |

## What takes the time that is left?
- The numbers beside the group names: `pg_contact_group_counts()` and `get_number_of_contacts('[None]')` read every membership, together about 1.1 s of the administrator's page.
- An index over both ids of a membership (`contact_id, contact_group_id` or the reverse) was tried on both servers and made nothing faster: the time is in reading `contacts`.
- On 100 contacts the page is as fast as before (25 to 30 ms).

## Tests?
- `tests/contacts_list_batches_test.php`: the shape of the reads, and every batch against one read of everything, on SQLite.

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/contact-list-filters.md
