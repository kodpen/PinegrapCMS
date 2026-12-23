---
name: unsubscribe-old-link
description: An e-mail's preferences link opens the whole page only for the contact it was sent to: how it is signed, who builds it, the unsubscribe card in every other case, what the card may do and never tells
module: email_address_moved
---

## Who does an e-mail's preferences link open the whole page for?
- Only the person it was sent to (`pg_email_link_contact()`, visitor not signed in, right signature). The signature carries the contact's number: `sig=<contact id>-<mac>`, the mac over the contact and the address with `ENCRYPTION_KEY` (`pg_email_preferences_signature()`, `includes/fn/mail.php`).
- That contact still has the address: the page, with the lists of every contact of the address. It moved, was deleted or merged away, or another contact has the address: the card below.
- A signature without a contact (the bare mac: a mail without a contact, a link sent before links carried one): the page of the address's contact, unless `audit_log` shows that a contact left the address (moved, emptied, deleted), whoever did it (`pg_email_left()`); then the card.
- The page, its save, the system layout and the designed page all ask this function; `sig` is passed on as it is.

## Which e-mails sign for a contact?
- Campaigns by the job, by Send now and in the web version (the recipient row's `contact_id`), a flow's marketing mail (the contact that has the address at the send), the `List-Unsubscribe` address of both, the link on `confirm_email_address.php` after a confirmed change.
- A form's `^^email_preferences_url^^` and a campaign's plain text test: the contact known, else the address's (`pg_contact_of_recipient()`).
- The address alone: a campaign recipient typed by hand, and an address no contact has.

## What does the link open in the other cases?
- A card of its own (`pg_email_link_left_html()`), on every site, whichever Email Preferences page the site has.
- It says that the link no longer opens the preferences of its address, the same sentence in every case, and offers "Unsubscribe" for a person who still gets e-mails and "Sign in" for choosing single lists.
- A save of the preferences form whose contact moved meanwhile gets the same card.
- A page of the type on the system layout, opened at its own address with such a link, leads to the card. A designed page opened that way shows its signed-out state.

## What does the Unsubscribe button do?
- The same as the one-click unsubscribe, through the same function: `pg_email_unsubscribe()` opts out every contact of the address the person has now and records one refusal.
- The right to do so is the signature over the old address, as for the one-click POST (`email-address-moved.md`). Opening the page writes nothing (mail scanners open links); the button checks the form token and the signature.
- Only moves the person made on the site are followed. After a move by staff nothing is found, so the answer sends the person to the link in a newer e-mail.

## What if the moved contact was merged into another one?
- The contact is gone, so the last address the person gave it on the site is taken, while any contact has it (`pg_email_last_given_addresses()`). Edit Contacts merges only contacts of one address, so the one that stays has it, until staff change it: that is not followed.

## What does the page never tell?
- The new address, that there is one, whose it is, or whether another contact has the old one: the holder of an old link may be anybody it was forwarded to. Every case gets the same sentences, before and after the button.

## Which cases keep their old answer?
- Signed in: the member's own preferences, whoever the link is for.
- The old address belonging to another contact also hides the move: the person who left it is not found from the old link, by the one-click POST either.
- A wrong signature: "The email preferences link is not valid."

Tests: `tests/email_address_moved_test.php`, `tests/email_preferences_link_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/email-preferences-address-proof.md, docs/memory/core/default-visitor-pages-hunt.md
