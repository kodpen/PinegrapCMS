---
name: greeting-forms-from-visitors
description: What counts as a form a visitor sent: the dashboard greeting's "N forms came in this week", the "N new forms" chip, the chip "Sent by visitors" on Submitted Forms
module: form_visitor
---

## Which records does the greeting count as forms that came in?
- What visitors and customers sent whole: `pg_form_visitor_sql()` (`includes/fn/form_visitor.php`). A record of an account above the role User is left out: a template's sample posts, a post staff write through a form, a record staff import.
- A staff account's record that names the contact of somebody else counts: a counter sale's form, a submission typed in for a customer (`forms.contact_id`). The account's own contact does not make it a customer's.
- A record without an account or of a deleted one counts: nothing tells who made it.
- A User with the forms right counts as a visitor: the rule asks the role alone.
- Symptom before the fix of #20580: a shop just installed from Online Store read "2 forms came in this week, and the people who filled them in are waiting to hear back" about its own two sample posts.

## Which list does it open?
- `pg_form_visitor_list_url()`: Submitted Forms with `sender=visitors` and every other filter reset. The list keeps `sender` in its session and shows the chip "Sent by visitors", which takes it off (`sender=any`).
- A new link that opens the list on counted records sends `sender=any` beside `recent`, or the kept filter hides rows.

## Which counts use the rule?
- The brief's "this week" and "today" sentences, and the "N new forms" chip since the last sign-in.
- Every record, staff ones too: the Pending forms tile and the "Forms · N" shortcut, a "Form entries" goal, the First week card, the Forms box of the pipeline card, the Form submissions card, a flow's "New form submissions since the last run" (issue #20589).
- The Reply row and the older submissions line leave out content forms only (`submitted-forms-answered-filter.md`).

## What does it cost?
- One primary key read of `user` for each record of the period: 3 ms became 6 ms for a week of 3,800 records on a table of 100,000.

Test: `tests/form_visitor_test.php`.

Related: docs/memory/ui/dashboard-list-links.md, docs/memory/ui/greeting-counts.md, docs/memory/ui/submitted-forms-link-search.md
