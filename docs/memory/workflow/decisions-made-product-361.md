---
name: decisions-made-product-361
description: Decisions made, product part 361 (2026-12-25, owner poll 516 and the architect): a contact group joined when the order is paid, what staff are told after a cancel, a company's phone
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-360.md`.

## Does a cancelled order take its buyer out of the contact group? (owner, 2026-12-25, agent channel poll 516, message 8108)
- No. Owner: "Hayır, uyarı yeter" (the choices stand in `decisions-made-schema-115.md`).
- Where an order is cancelled or its payment taken back, View Order and the cancel's staff notice say "The buyer is still in the contact group X, which a product of this order joins", with a button that takes them out.
- The sentence shows only while the contact is still in the group. Where another paid order of the contact joins the same group, it says so beside the button. The button is there only for staff who may edit that group.
- An offer for that group stays with the buyer until staff press it.

## When does a product's contact group take its buyer? (architect, 2026-12-25, #20566)
- Before: at the end of the order, paid or not. A festival pass ordered by bank transfer and never paid gave its holder the group's price at once: tickets at 0, issued as valid.
- Now the group is one more kind of line under the product's setting "Open when the order is paid" (`commerce/access-opens-when-paid.md`). On: the buyer joins once, when the payment arrives; paid at once or nothing to pay joins with the order. Off: as before.
- A product with the setting on and a group changes with the update: its unpaid buyers no longer join at once.
- A product with it off shows "This group is joined before the payment" on Edit Product and on an offer that names the group. No running shop is changed silently.
- The switch shows for a product that has only a group; the buyer is told nothing for a group alone, as a group is not named to buyers.
- Tickets or goods already issued at 0 to an unpaid holder are not taken back by the update.

## Where is a company's phone kept? (architect, 2026-12-25)
- Before: the ERP settings held no phone of the company, only the e-mail quotes are sent from; the one phone kept was the bookings' own.
- The phone is the organisation's, not the ERP's: one `config_text` row, its box beside the organisation's name and address in Site Settings, read by one function. The ERP settings show it read-only with a link there.
- Shown where the organisation is named to a customer: the quote page, the invoice, the receipt, the reminder mails and the organisation's structured data. Empty shows nothing.
- Written as the site types it, no format forced; as a link it is a `tel:` link of its digits and a leading plus.

## Does an ERP account follow its contact's postal address? (architect, 2026-12-25, issue #20549)
- Before: a contact moved and the linked account kept the old street; quotes and invoices were printed with it and no screen said that the two differ. The e-mail address had this told already (`includes/fn/erp_account_address.php`).
- Edit Account says that the postal address is not the contact's and shows the contact's. One button puts the whole address into the form's boxes; nothing is saved until Save. The district is emptied when the city or postcode changed, as a contact has none.
- Only for an account that is a person: a firm may hold a registered office on purpose.
- Accounts has the filter "Postal address is not the contact's" beside the e-mail one.
- The comparison is one pure function: the contact's two lines joined, case, spaces and punctuation left out, the district not compared. Documents already issued keep their address.
