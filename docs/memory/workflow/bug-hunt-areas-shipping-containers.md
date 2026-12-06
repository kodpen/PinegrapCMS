---
name: bug-hunt-areas-shipping-containers
description: Bug hunt of the shipping containers (2026-12-06, #14024): Create/Edit Container, All Containers, delete, and the checkout packing that reads a container; what it fixed and what read clean
---

## Which area?
- `add_container.php`, `edit_container.php`, `view_containers.php`, `includes/forms/container_form.php`, `includes/fn/container_list_edit.php`, and `get_shipping_realtime_rate()` in `shipping.php`, where checkout packs cart items into containers with BoxPacker (`commerce/container-packing.md`).

## What did it fix?
- A tall item that fitted a container only on its side was handed to BoxPacker, which keeps items flat and threw: the cart got no UPS/USPS real-time rate. Now `pg_container_item_fits()` checks it kept flat.
- The box's maximum weight was a fixed 9999999 lb, below a container weight the form takes: nothing was packed. Now the box takes its own weight plus every item.
- The cost check read a plain number while the save used `pg_parse_amount()`: the list's quick edit refused "1.250,00", and "1.250" on a comma-decimal panel was checked as 1.25 but stored as 1250. Now `pg_container_cost_problem()`.

## What read clean?
- Rights: all three screens and the quick edit use `validate_ecommerce_access()` rules (role below User, or `manage_ecommerce`); the quick edit answers in JSON with its own token check.
- CSRF on create, edit, delete and quick edit; a list posted as a field is refused; names are escaped in the list, the form and the Last Modified row; the Summary script writes with `.text()`.
- Zero, negative, comma and oversized sizes and weights are refused on the screens and the quick edit; the site's units are converted once on create, edit and quick edit.
- No table stores a container's id, so a deleted container leaves nothing behind; a stale edit link answers 404.
- BoxPacker's `floor()` of layer widths did not change the box count for inch figures tried (0.5, 0.9, 1.5, 5.9 in).

## What was seen and left?
- A size with a thousands separator ("1.234,5") is refused with "must be greater than zero"; sizes that large are not real boxes.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/container-shared-form.md, docs/memory/ui/container-form-units.md, docs/memory/commerce/container-packing.md
