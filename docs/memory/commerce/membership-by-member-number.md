---
name: membership-by-member-number
description: A membership is activated through the address on file (link, confirm_membership.php, membership_activations, staff's answer); a verified account links one by member number, and which end date it gets
module: membership_link, membership_activation
---

## How does an account link a membership?
- An account with a verified e-mail address links a membership to itself by member number when the membership's contact has the same address.
- The refusal of a members' page (403, no membership on the account) links there. A page of the Membership Entrance type stays open to a signed-in account without a membership (`pg_membership_entrance_forwards()`); members and staff are sent on.
- A member who renews without signing in gets a second contact and number; what holds until staff merge them: `order-member-on-file.md`.

## Which end date does the account's contact get?
- Its own contact has no member ID: the linked membership's own end. An old Expiration Date still on it is no membership (`pg_order_membership_counted_end()`, `membership-one-year-hunt.md`). Before, the later of the two dates won, so the person stayed a member until the old one.
- It has the same member ID: the later end. A linked membership without an end is lifetime, and so is an own one.
- `pg_membership_link_end()` holds this for the entrance page, the Membership widget and staff's "Confirm the account". Dates already stored stay as they are.

## How is a membership activated?
- A membership is activated, and a contact's address changed by it, only through the address on file.
- `pg_member_activate()` checks the form and hands over to `pg_membership_activation_request()` (`includes/fn/membership_activation.php`); `pg_member_activate_write()` holds the writes.
- A link of the e-mail opens `confirm_membership.php`: a visit shows a button, only its POST acts. The password is chosen there, so the entrance screens and the membership widget draw no password boxes; those of a site's own layout are taken out (`pg_link_request_form_html()`).
- The e-mail carries a second link, "This was not me", which ends the request and writes the bell line `membership_refused`.
- An address a sign-in provider vouched for counts as confirmed when it is the one on file.

## What does the entrance screen answer?
- One sentence for every request: "If the details match, we have sent an e-mail." The work is done after the answer went out (`pg_membership_activation_send()`).
- Errors that do not depend on the membership (an empty field, an address or username in use) are shown before it; while accounts are not disclosed an address in use ends with the sentence (`core/sign-up-by-link.md`).
- Requests count per member number and per visitor address, by the sign-in throttle's limits in buckets of their own (`mact…` in `waf_rate`); at most five e-mails a day go to one contact (`mactmail`).

## Where is a request kept?
- `membership_activations` (11.0.356), one row per contact: a later request replaces the earlier one. Only the SHA-256 of the two tokens is stored; no password, IP address or user agent.
- 24 hours, as the set password link. Swept with each request and by `membership_job.php`; a merged contact is followed, a deleted one takes its row along, the erasure deletes it.

## What if the contact has no address on file?
- The link goes to the typed address; the account opens without a contact, and the bell line `membership_waits` reaches those who may edit the contact.
- Staff answer on Edit Contact ("Confirm the account" or "Refuse"). Confirmed, the account takes the contact and the contact the account's address; an account that has a contact by now gets the member number and end date there, as linking does.
- While an account waits, a further request for that contact sends nothing.

## What if the address on file is no longer read?
- The member asks staff, who change it on Edit Contact.
