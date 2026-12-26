---
name: greeting-forms-from-visitors
description: What counts as a form a visitor sent: the dashboard greeting, Pending forms, Form entries goals, First week, the pipeline, a flow's new form submissions, "Sent by visitors" on Submitted Forms
module: form_visitor
---

## Which records does the greeting count as forms that came in?
- What visitors and customers sent whole: `pg_form_visitor_sql()` (`includes/fn/form_visitor.php`). A record of an account above the role User is left out: a template's sample posts, a post staff write through a form, a record staff import.
- A staff account's record that names the contact of somebody else counts: a counter sale's form, a submission typed in for a customer (`forms.contact_id`). The account's own contact does not make it a customer's.
- A record without an account or of a deleted one counts: nothing tells who made it.
- A User with the forms right counts as a visitor: the rule asks the role alone.
- Through the API, by a flow or by an import: the account it runs as is staff, so it counts only with a customer named.
- Symptom before the fix of #20580: a shop just installed from Online Store read "2 forms came in this week, and the people who filled them in are waiting to hear back" about its own two sample posts.

## Which list does it open?
- `pg_form_visitor_list_url()`: Submitted Forms with `sender=visitors` and every other filter reset; its third argument adds `recent=1`, the last 24 hours, for the Pending forms tile and the "Forms · N" shortcut. The list keeps `sender` in its session and shows the chip "Sent by visitors", which takes it off (`sender=any`).
- A new link that opens the list on counted records sends `sender=any` beside `recent`, or the kept filter hides rows.

## Which counts use the rule?
- Every count that speaks of what came in: the brief's sentences, the "N new forms" chip, the Pending forms tile and the "Forms · N" shortcut, a "Form entries" goal (on one form too), the First week card, the pipeline card's Forms box, a flow's "New form submissions since the last run". Before #20589 all but the first two took the team's own posts too.
- A goal counts live, so one already running fell by the staff records on the update; the goal form and the goal's drawer say what is counted (`pg_dashboard_v2_goal_forms_text()`).
- Every record, staff ones too: the bars of the Form submissions card (how many each form got), the menu's Unread count and the daily digest (the bell's notifications).

## Why does the Reply row not use it?
- The Reply row, the older submissions line and the foot of the Form submissions card are a list of work: what nobody answered, on a form that waits for a reply. A request staff typed in from the phone, one sent through the API or an import of requests waits as well, and "No customer" is the box's first choice, so the rule would drop people who wait. The team's posts are out already, as content forms (`submitted-forms-answered-filter.md`).

## Whose are the starter's sample records?
- The administrator's on a new classic installation (`platform/install-starter-samples-owner.md`): every count above that uses the rule and "Sent by visitors" leave them out (confirmed 1, 2026-12-25).
- A site installed before #20739 keeps them under a deleted account: they stay in "Sent by visitors" and in each period that holds the installation's day.
- On both, nine staff directory samples wait for a reply: the Reply row names them on the first day, then the older submissions line, until somebody answers or deletes them.

## What does it cost?
- One primary key read of `user` for each record of the period: 3 ms became 6 ms for a week of 3,800 records on a table of 100,000.
- On 200,000 records and 20,000 accounts: a month's count 6 → 14 ms (range on `submitted_timestamp`, `user` by its primary key), a goal over a year 24 → 101 ms (a full read before and after). No new index.

Test: `tests/form_visitor_test.php`.

Related: docs/memory/ui/dashboard-list-links.md, docs/memory/ui/greeting-counts.md, docs/memory/ui/submitted-forms-link-search.md
