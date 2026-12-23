---
name: bought-access-shown
description: Where a buyer reads about bought access: a file names the day it ended and the order, the Account widget lists it, the Membership widget links one by member number
module: order_access_account, membership_link, widgets
---

## What does a file say when the access to its folder has ended?
- What a page of the same folder says: the day the access ended and a link to the order that sold it (`get_file.php`, `pg_order_access_ended_message()`; a members' file `pg_membership_page_ended_message()`).
- Only the signed-in visitor whose own access it was reads the day and the order. Everybody else keeps the general sentence.

## Where does a designed account page list the access an account bought?
- The Account widget lists it with its last day, as the classic My Account page does (`pg_order_access_bought()`).

## What does the designed Membership widget show a signed-in account?
- The member number form of the classic Membership Entrance page (`membership-by-member-number.md`). It posts to `membership_entrance.php`, and every answer comes back to the widget's own page when `return_to` is a local address.
- The refusal is one sentence whatever the reason.
