---
name: customer-value-one-customer
description: Customers Report: a customer who orders without an e-mail address and gives one later is counted once; which address such an order joins, two addresses, merged contacts
module: customer_values
---

## A customer rings first and gives an address later: one customer or two?
- One. Architect (2026-12-24): the contact's older orders count with the address, so repeat purchase, value per customer, cohorts and groups see one customer. Before, the orders without an address stayed under the contact and the later ones under the address: two customers with one order each.
- The cohort month and the first-time order are the first order of the joined customer.

## Which address does an order without one join?
- The orders before the contact's first address join that address. A later order without one joins the address the contact gave last.
- Only an order that counts in the base currency tells an address: a cancelled one, or a marketplace order in another unit, joins nothing.

## Who stays apart?
- A contact that gives two addresses over time is still one customer for each address: the address is the key, the contact only places an order that has none.
- Two contacts that share an address are one customer, with the orders of both that have no address.
- An order with neither address nor contact is not placed (`unplaced`).
- A merged contact: a merge moves the orders to the contact that stays, and the next rebuild reads them there.
