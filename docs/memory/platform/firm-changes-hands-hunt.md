---
name: firm-changes-hands-hunt
description: Bug hunt of a small shop sold with its running site (PR 22998): the old company's İşbaşı cards, Stripe refunds, old name in more places, old carrier parcels; clean, left
---

## Which story was it?
- A shop is sold and the new owner takes its running site over. On one day the name, logo, address and tax number change; the old owner's account is closed and his work passes on; orders, vouchers and pre-orders stay open; the payment and carrier accounts are swapped while parcels are on the way.

## What was fixed (PR #22998)?
- İşbaşı moved to the new firm's company: invoices still carried the old company's card codes, and no new card was linked by itself. The cards are now set aside: `erp/erp-edoc-account-sync.md`.
- A refund or void of a payment the earlier Stripe account took said only "No such payment_intent". It now says which account refunds it and that the return request takes it by "Record a refund made another way" (`pg_payment_stripe_other_account_failure()`).
- The save of the Organization card did not name menus, offers, stock locations, booking services, the contact for bookings, queue places, volunteer shifts, event locations, choices of form fields, a page's own JSON-LD, meta tags and comment texts, a person's mail signature, or the sender Shippo prints on labels. All are in `pg_company_renamed_places()` and `pg_company_renamed_texts()`.
- Three parcels in a row the new carrier account does not know stopped the hourly tracking for that service, so the new account's parcels waited hours or days. A 404 in the service's own JSON no longer counts as a failure of the service (`pg_shipment_tracking_unknown()`).
- Connections (`connections.php`) printed errors and notices but no warning, so what Paraşüt, Xero, GitHub's Disconnect and the İşbaşı line above had to say was dropped. It prints `get_messages()`, and a Save that leaves a warning stays on the page instead of returning to the card that led there.

## What read clean?
- Papers of a past day keep the old firm (`company-of-the-papers-day.md`): invoice, order sheet, packing slip, delivery note, certificate, receipts.
- The site's Organization structured data, product feeds, campaign footers and passkey mail read today's name when made.
- Paraşüt moved to another company: its documents and contacts are checked before use. An incoming e-invoice to the old tax number, the bank account's IBAN and the support address are followed by their own notices.
- A payment service changed for a different one; keys missing or refused.

## What was left, and why?
- Issue #23009: subscriptions paid by a card of the earlier Stripe account cannot renew, and "Update card" fails at the same service.
- An old logo's file, once deleted or renamed in Files, is gone from old invoices drawn again: the kept details hold its name, and the file's usage list does not say so.
- Geliver, Sendcloud, Aras, Basit Kargo and Kargonomi keep the sender's address on their side, by an id or their default: a change here cannot reach it and the save does not mention it.
- An İşbaşı invoice sent before the change is polled in the new company, which answers it has none; its row and PDF stay.
- The closing of the old owner's account, vouchers and pre-orders, and the invoice series were not walked again; the first has its own hunts (`core/user-hand-over.md`, `workspace/employee-leaves-hunt.md`).

## Which tests hold it?
- `erp_edoc_company_changed_test.php`, `payment_stripe_test.php`, `company_tax_number_changed_test.php`, `shipment_tracking_test.php`, `connections_page_finishes_test.php`. No live Stripe, İşbaşı or carrier account was called.
