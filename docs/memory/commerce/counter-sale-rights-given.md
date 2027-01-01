---
name: counter-sale-rights-given
description: Which account a counter sale gave its points and folder access to, or nobody: the rights_given line in the audit trail, its one reader, and what a cancel, a refund and a restore do by it (#24068)
module: contact_merged_orders
---

## Whose points and folder does a cancelled counter sale take back?
- The account the sale gave them to, and nobody's when it gave them to nobody: a contact without an account at the sale keeps what the account linked to it later earned or was given elsewhere. A restore, a return's refund and a refund by lines follow the same answer.
- Before, they were taken from the account the contact had on the day of the cancel, and a restore gave it what the sale never gave.
- Membership days were given to the contact, so they go back as before.

## How is it known?
- The audit trail. Architect (2027-01-01): the fact is written at the sale, as one line of the trail; not as a row of `order_refunds` (that table is money and refunds, and a row of zero would be a new exception for every reader), and without a new column.
- Line: type `order`, action `rights_given`, `rights_user_id` (0 = nobody). A line that waited for its payment or its pre-order day is written on the day it opens, with its order lines in `rights_lines`.
