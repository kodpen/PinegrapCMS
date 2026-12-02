---
name: shop-desk-first-use
description: Plan (owner 2026-12-02): what a first counter sale, its cancel and a first shipping method meet in the panel; five steps that share no file, OL1, OS1, SM1, SZ1, CS1
priority: 6
---

## What is asked?
- Owner (2026-12-02): "Arayüz turlarına devam edermisin faydalı oluyor". The third tour of dev.pinegrap.com walked the shop's back office: a counter sale, its order, its cancel, a first shipping method.

## What was seen?
- Orders: the list opens on Type "Online" and Status "Complete or Exported", kept in the session. A counter sale made with the list's own "Add order" button is not listed afterwards: "No record found", chip "All 0"; with "All types" the row is there. Nothing says the filters hide orders.
- The order of a walk-in counter sale: the Customer card says "No contact", "User admin" (the operator who sold) and "Opt-In Yes" (nobody was asked). Nothing says how it was paid; the counter's own card said "Cash".
- "Cancel Order": the box asks "Are you sure…" and for a reason and names only the payment. It does not say whether the customer is mailed, that gift cards and commissions end, or that the stock stays as sold. Afterwards the order reads "Cancelled" beside "Paid", with a row "Cancellation reason: - <date>".
- Create Shipping Method saves with no zone; such a method is offered to no address (`shipping.php` finds methods through `shipping_methods_zones_xref`) and neither the form nor the list says so. The shopper reads "We cannot ship to this address".
- "Primary Weight Rate" and "Secondary Weight Rate" (method, zone) and the product's "Primary/Secondary Weight Points" have no help; the Turkish of "Don't apply to first item" reads as "application to the first item"; the list's headings are cut ("Birincil A. Ücreti"); "Protected" is not explained.
- Create Zone on a site with old country rows lists "Vatikan" twice.
- The counter's product box shows nothing for one letter: it searches from two.

## Which rules stay?
- A counter sale's `payment_method` stays empty, the payment is the ERP's receipt (`commerce/counter-sale-cart-session.md`); `orders.user_id` of a local order is the operator, the buyer is the picked contact (`pg_order_rights_user_id()`).
- An operator may cancel a shipped order (`commerce/order-cancel-shipping-gate.md`); a cancel leaves the ERP invoice alone.
- A method may be saved with no zone, as one being prepared: the screen warns and does not refuse.
- Running sites keep their country rows (`commerce/country-names-display.md`).

## Which steps?
- OL1 (S) Orders list: the empty list names what its filters hide and offers the way out. Opened on a sandbox.
- OS1 (M) Order screen: a counter sale's Customer and Payment cards; the cancel box says what a cancel does; the cancelled order's rows. Opened on a sandbox.
- SM1 (M) Shipping methods: a method with no zone is marked on the form and the list; the fee fields are explained; wording. Opened on a sandbox.
- SZ1 (S) Zone form and the product's weight points: help, the zone with no country, twin country labels. Opened on a sandbox.
- CS1 (S) Counter sale: the product box says it needs two letters. Opened on a sandbox.

## Where is each step written?
- OL1 and OS1: `shop-desk-first-use-steps.md`. SM1, SZ1 and CS1: `shop-desk-first-use-steps-2.md`.
- The five steps share no file with each other: any order, side by side. SZ1 adds two help lines to `product_builder.php`, where `product-name-field.md` also works.

## What waits for the owner?
- Poll 21 (2026-12-02): whether the Orders list opens on every type. OL1 does not wait: it is built the same under either answer; a yes becomes a step the architect adds.
- Poll 22 (2026-12-02): whether a cancel puts the stock back. OS1 does not wait: its box says what is true today; the answer becomes a plan of its own.

## Close-out
- The architect deletes this file and its two `-steps` files once the five steps have landed.

Related: docs/memory/commerce/order-cancellation-flow.md, docs/memory/ui/shipping-method-shared-form.md
