---
name: unsubscribe-old-link
description: The unsubscribe / e-mail preferences link of an old e-mail once no contact has its address (changed, merged or deleted): the card with an Unsubscribe button, what it may do, what it never tells
module: email_address_moved
---

## What does the preferences link of an old e-mail open when no contact has the address any more?
- `email_preferences.php`, visitor not signed in, right signature: a card of its own (`pg_email_link_left_html()`), on every site, whichever Email Preferences page the site has.
- It says the link's address is on no mailing list any more and offers "Unsubscribe" for a person who changed the address and still gets e-mails, and "Sign in" for choosing single lists.
- Before (#18405) it ended in "A contact for that email address could not be found.", with no way on, while the person went on getting mail at the new address.
- A save of the preferences form whose contact moved meanwhile gets the same card.
- A page of the type on the system layout, opened at its own address with such a link, leads to the card. A designed page opened that way shows its signed-out state, as for any link it cannot use.

## What does the Unsubscribe button do?
- The same as the one-click unsubscribe, through the same function: `pg_email_unsubscribe()` opts out every contact of the address the person has now and records one refusal.
- The right to do so is the signature over the old address, as for the one-click POST (`email-address-moved.md`). Opening the page writes nothing, as mail scanners open links; the button checks the form token and the signature again.
- Only moves the person made on the site are followed. After a move by staff nothing is found, so the answer sends the person to the link in a newer e-mail.

## What if the moved contact was merged into another one?
- The contact is gone, so the last address the person gave it on the site is taken, while any contact has it (`pg_email_last_given_addresses()`). Edit Contacts merges only contacts of one address, so the one that stays has it, until staff change it: that is not followed.

## What does the page never tell?
- The new address, that there is one, or whose it is: the holder of an old link may be anybody it was forwarded to. "Moved" and "deleted" get the same sentences, before and after the button.

## Which cases keep their old answer?
- The old address belongs to another contact now: that contact's preferences open.
- Signed in: the member's own preferences, whoever the link is for.
- The old address belonging to another contact also hides the move: the person who left it is not found from the old link, by the one-click POST either.
- A wrong signature: "The email preferences link is not valid."

Test: `tests/email_address_moved_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/email-preferences-address-proof.md, docs/memory/core/default-visitor-pages-hunt.md
