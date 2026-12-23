---
name: staff-who-is-customer-hunt
description: Bug hunt of a member of staff who also buys from the shop (2026-12-23): which side of the person changes, mails or counts the other, and what stays when they leave the firm
---

## What happens when one person is both staff and customer?
- The panel user and the contact are two records joined by `user.user_contact`; the orders, points, memberships and subscriptions hang on the user, the campaign answers on the contact.

Related: docs/memory/commerce/guest-becomes-member-hunt.md, docs/memory/core/person-records-merge-census-links.md, docs/memory/core/email-address-moved.md
