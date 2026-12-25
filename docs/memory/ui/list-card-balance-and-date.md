---
name: list-card-balance-and-date
description: The four columns the phone card shows on ERP Accounts, Submitted Forms, Returns, Subscriptions, sent Messages and other lists, and why; Cart quotes has no total
module: erp_account_list, submitted_form_list, messages_sends
---

## Which columns does each of these lists mark for its phone card?
- The rule of the mark (`'card' => true` on a column's spec): `list-table-phone.md`. The desktop table keeps its order; the card follows that order among the marked ones.
- ERP Accounts: Type, City, Balance, Direction ("owes you" / "you owe", with "Over limit"). Unmarked, the card held Type, Contact, the tax number and City, and the balance stood only behind "Details" (#19730).
- Submitted Forms: Reference Code, Status, Contact, Submitted. Contact is empty for a visitor's form, so the date has to be there.
- Incoming e-invoices: Date, Supplier, Total, Status. Delivery Notes: Shipment Date, Account, Delivered to, Status.
- Subscriptions: Customer, Amount, Status, Next charge. Returns: Customer, Status, Requested on, Refund due by. Pick waves: Made on, Units, Status, Packed.
- Accountant, sales and purchases: Document Number, Account, Total, Status under the document's date, which heads the card (#19899). Messages, sent: To, Channel, Status, Date.

## Why are Page, SEO and Payment of Submitted Forms not marked?
- They are added to some lists only, and a card takes four marks at most, in the list's order: a fifth mark before Submitted would push the date off the card.

## Why does Cart quotes have no Total?
- A cart quote keeps no price and no currency: its link fills the cart at the store's prices of that day (`commerce/cart-quotes.md`). Its card (Customer, Items, Status, Valid until) needs no mark.

Related: docs/memory/ui/list-table-phone.md, docs/memory/commerce/cart-quotes.md
