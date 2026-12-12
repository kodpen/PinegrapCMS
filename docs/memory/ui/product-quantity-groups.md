---
name: product-quantity-groups
description: Product screen: the Product Form's and the Submit Form/Add Comment quantity choices, two settings each in its own group (ES6)
---

## Where are the two quantity choices?
- Architect (2026-12-12): `form_quantity_type` (Product Form) and `submit_form_quantity_type` (Submit Form and Add Comment) are two things, read apart by the cart and Express Order; both keep their defaults.
- Since ES6 each sits in its own group under the legend "When a customer buys more than one": the Product Form's inside its switch panel, the other in its own accordion item of "After the sale", open when either switch is on. Before, it hid inside Add Comment's panel, so with only Submit Form on it was not seen.
- Test: `tests/product_builder_details_fold_test.php`.

Related: docs/memory/ui/product-ease-round.md
