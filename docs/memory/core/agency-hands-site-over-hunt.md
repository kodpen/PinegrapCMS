---
name: agency-hands-site-over-hunt
description: Bug hunt of an agency handing a site to its customer (PR #19023): its address among the mail recipients, bell lines meant for a gone account; what read clean, what was left
module: mail_recipients, bell_readers
---

## Where does the agency's address go on receiving the site's mail?
- A changed Support E-mail Address named the pages, forms and campaign profiles with the old one, but not Alert recipients, Overdue reminders, the accountant's e-mail, the reward program's copy, the products' Order Receipt BCC and E-mail Page BCC, and the addresses of form field choices. It names them now.
- `includes/fn/mail_recipients.php` lists every recipient setting and record: a new one is added there. Nothing is changed by itself: an address may be meant.
- Delete Selected on the users list says where a deleted account's address is still a recipient (`pg_mail_recipients_left()`): whole addresses, each place read once however many accounts go.

## Who reads a bell line meant for an account that is gone?
- `pg_bell_readers($people, $role)` (`includes/fn/bell_readers.php`): the people it is meant for while enabled and of a role that opens the screen, else everybody of that role. Before, the line was written to the gone account and nobody saw it.
- It is asked by a release bundle not published at its time, a customer's answer on the agency summary, and a guest's comment or verdict on a prototype link. A new line addressed to a record's maker asks it too.

## What does the set-up card's Team step count?
- Another enabled account that signed in. A deleted account's `dashboard_layout` row stays and counted as the team. A card that closed itself stays closed.

## What read clean?
- Tried on a sandbox: 160 list and settings screens as the customer's administrator, with every record's maker an account that is gone: no error. 45 screens of a User-role employee with forms, commerce and folder rights.
- Read in the code: a page's own publish time, scheduled campaigns, supplier feeds, translations and backups ask for no person; the site's connected accounts (`user_id` 0) stay when who connected them is deleted; a page review's person is let go; an overdue invoice's follow-up is not opened for a gone maker and the digest still goes.

## What was left?
- A release bundle timed by a deleted account is held, not published by somebody else: a person sets the time again. One timed by a disabled account still goes out in its name.
- Edit User (held): its Delete does not name the recipients, and switching an account off says nothing of what stops (issue #19032).
- An e-mail box of a flow keeps a typed address; neither the save nor the deletion names it.
- No screen was found that takes test visits out of the visitor statistics; their retention removes them (read).

## What was not tried?
- A payment, a real mail, a backup to a cloud account, deleting test orders (`commerce/order-delete.md`), a visitor's view of a post whose writer is gone.

Tests: `tests/mail_recipients_test.php`, `bell_readers_test.php`, `launch_journey_facts_test.php`.

Related: docs/memory/core/user-disabled.md, docs/memory/core/user-write.md, docs/memory/workspace/gone-person-work.md, docs/memory/platform/company-renamed-hunt.md
