---
name: encryption-key-reset-links
description: What Reset Encryption Key does with the links already sent (bookings, waiting numbers, volunteers, jurors), what its confirmation counts, and how staff give each person a new link
module: encryption_key, booking_link_again
---

## What happens to a link already sent when the key is reset?
- It stops working, whatever the key was before. `pg_encryption_key_links_remake()` runs for every reset: the stored hashes are made again with the new key, so the next message or My Account carries a link that opens.
- The signed set password link and the launch summary's link go the same way. A "Forgot password" token is random, not made with the key, and stays.

## What does the confirmation count?
- The four kinds of `pg_encryption_key_link_kinds()`, read at that moment, in the form and again in the save: upcoming bookings, people waiting now, volunteers with a link, jurors invited. A kind with none is left out of the sentence. A new kind of signed link whose hash is stored is added to that list, with its words in `pg_encryption_key_link_labels()`.

## In which order are the key and the hashes written?
- `pg_encryption_key_reset_write()` keeps the order (#20124). On a site with its own key a reset holds the hashes and the key's line together: the hashes are made in one transaction, `config.php` is written inside it, and it is committed only when the file was written. A reset that stops half way leaves no hash made with a key that was never written, and one whose hashes cannot be made writes no key.
- Before either, the old key is kept for the marks made with it (`core/person-marks-outlive-key-reset.md`).
- A site without its own key makes the hashes first: no link is accepted there until the key is written, and one made before must not open after it.

## How do staff give a new link?
- Booking: "Send the link again" on the booking's page, while the booking is confirmed, ahead and has an e-mail address. `pg_booking_link_again_send()` gives a link to a booking that has none, leaves the one it has, and mails the confirmation to the booking's address; the trail says it was sent, without the address.
- The language is that of the deposit's order, else of the last mail about the booking, else the site's.
- With no e-mail campaign profile on for confirmed bookings nothing goes out, and staff are told so. A requested booking gets its link when staff confirm it.
- The button has a form of its own on the page: Enter in a field saves the booking, it does not send.
- Volunteer: "Send sign-up link" on the volunteer programme. Juror: "Send the link again" on the application programme.
- A waiting number has no button: staff call it from the panel and its page lives only for the visit.
