---
name: member-moves-shared-address
description: Which contacts take the new address when a signed-in member changes it on Email Preferences while a family shares the old one: their own, not the relatives'; a member without a name; waiting campaigns
module: contact_of_person, email_address_moved
---

## Whose address changes when a member of a family changes it on Email Preferences?
- The member's own contact and those not told apart from it by first name (`pg_contacts_going_along()`, [[contact-of-person]]). The relatives keep address, opt-in, lists and the "Last Modified" of their contact; before, every contact of the address moved.
- The member's own contact is always among them, also when its stored address was another one than the account's.
- The answers of the same save (campaign e-mails, lists) belong to those who move. A save that leaves the address as it is answers for every contact of the address, as before: an opt-out belongs to the address. Another letter case is no change.

Test: `tests/member_moves_shared_address_test.php`.

Related: docs/memory/core/contact-of-person.md, docs/memory/core/email-address-moved.md, docs/memory/core/family-shares-address-hunt.md
