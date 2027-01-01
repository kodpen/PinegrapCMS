---
name: customer-texts-four-languages-hunt
description: Bug hunt (2027-01-01, #24138) of the texts customers read that were added since 28 December, in Turkish, German, Spanish and French: what was read, fixed, reads clean and was left
module: lang_pack, subscriptions_account, order_page_facts, booking_deposit_pay
---

## What was read?
- The 4,232 pack wordings added or changed since 2026-12-28; the 488 of them in files that serve visitors, mails and the storefront API were read in the four languages, then beside the older texts of the same page.
- Drawn on a sandbox in each language: My Account's subscriptions, the order page with a refund, the booking's page, Edit Booking, Site Settings > Bookings.

## What was fixed?
- German "Yes, cancel" was "Ja, abbrechen": under "Abonnement kündigen" or "Buchung stornieren" it reads as leaving the question. It is "Ja, stornieren".
- "Net Total", what is left of an order after a refund, was "Total HT" in French and "Nettosumme" in German: a price before tax. Every pack now says "total after the refund".
- "Your membership ended on …", "Your access to what you bought has ended." and "The access that comes with … ends with the next payment." were English in German, Spanish and French.
- German "approved for you" was "für Sie freigegeben", open for you to see; a proof the shop approved is "in Ihrem Namen freigegeben".
- French "It can be taken back" was "repris", the word of the Resume button. It is "Vous pouvez l’annuler"; a date after "until" takes "jusqu’au".

## Which thing has one name now?
- A subscription's charge, label, sentences and e-mail: Sonraki ödeme, Nächste Abbuchung, Próximo cobro, Prochain prélèvement. Not tahsilat or çekim, cargo, débit.
- A skipped delivery: auslassen, sauter. Not überspringen, ignorer.
- A booking's deposit: Kapora, Anzahlung, Anticipo, Acompte. Its label is the key `Deposit (of a booking)`; plain `Deposit` is a car's down payment, and "Depósito" in Spanish is money given back.

## What reads clean?
- Withdrawal, return, proof and ticket pages and their mails; the cart's and checkout's refusals; the payment's return page; store credit, access and review mails.
- Numbers, negations and the form of address of every sentence that says "you", compared with the English by a script: no fault.
- The language of a mail sent by staff or a job: a booking's, a proof's, a pre-order's and a subscription's mail is built in the customer's language (read in the code). A cancelled booking's reason is built again for the buyer.
- A product named `L'Arôme {doux}` and a customer `O'Brien {var:1}` are printed as typed.

## What was left?
- "Only 1 can still be pre-ordered" has a plural verb in German, Spanish and French; pre-orders were in another PR's hands (#24111).
- The heading "Proofs" of the order page is "Probeabzüge" in German, its sentences say "Korrekturabzug": the key is also a photographer's proofs.
- No mail was sent through a mail server, no language was tried as a site's second one, and the four texts of a skip that ends an access came with #24125.

Tests: `tests/customer_texts_four_languages_test.php`, `tests/customer_mails_every_pack_test.php`.

Related: docs/memory/core/wording-read-on-screens.md, docs/memory/core/customer-mails-every-pack.md
