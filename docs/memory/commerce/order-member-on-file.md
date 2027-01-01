---
name: order-member-on-file
description: View Order says when a membership went to another contact than the member on file with the order's address and name (#24118); what such a pair does until staff merge it
module: order_member_on_file
---

## What happens when a member on file renews without signing in?
- The membership goes to the contact the checkout made, with a member number of its own made from the order (`pg_order_complete_line_membership()`). Nothing is given to a typed address by itself: several members can share one (one office), and the buyer may not be its owner.
- View Order says so above the order (`pg_order_member_on_file_html()`, #24124): one contact is named with its member number and linked, of two or more only how many there are. Staff who may merge get a button to All Duplicate Contacts.

## When does the notice stand?
- The order is complete or exported and still holds membership days (`pg_order_membership_sold()`): not after a cancel or when every unit came back.
- Another contact has the billing address, for a counter sale, which keeps none, the address of the customer's own contact (`pg_order_member_on_file_address()`, #24166) (`pg_email_address_sql()`), the billing name (`pg_person_name_same()`: capitals, accents, spaces, the order of the names and a second name are no difference) and a member number of its own. A contact with the same member number is renewed together and is not named.
- It goes when the contacts are merged, when the order's contact has no member number any more, and when both have the same one.
- Only contacts the viewer may open count (`pg_can_open_contact()`); without the right to contacts nothing is said.

## What does such a pair do until staff merge it?
- The member on file stays in My Expired Members and under the rule "membership expired", and the membership ending e-mail goes out for the old contact. Architect (2027-01-01): the lists and the e-mail stay as they are.
- At an early renewal the days left are not added: the new contact counts from the day of the order. Staff write the end date by hand, on the old contact or on the merged one.
- Merging keeps the number of the membership that runs longest (`core/contact-merge-columns.md`), usually the new one; the merge's question names both numbers before (`core/contact-merge-member-id.md`).
- Not built: asking for the member number at the checkout, or giving the days to the contact on file with one press.

Related: docs/memory/commerce/membership-by-member-number.md, docs/memory/commerce/guest-becomes-member-hunt.md, docs/memory/core/contact-merge-member-id.md
