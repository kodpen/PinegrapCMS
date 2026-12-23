---
name: offer-group-tree
description: An offer on a product group counts the products of the group and of every group under it, variant sets included; the discount, the condition and the offer editor's count read one function (#18975)
module: ecommerce
---

## Which products does an offer on a group reach?
- Those placed in the group and those placed in any group under it, however deep, variant sets included. The result "discount on a product group" and the condition "Cart contains a product from these groups" read the same way, and so do offers stored before (Owner, 2026-12-23, poll 404).
- There is no box for it on the screen, no column and no migration step.
- Symptom before: 20% off "Spring", whose 300 products stand in 100 variant sets under it, discounted nothing.
