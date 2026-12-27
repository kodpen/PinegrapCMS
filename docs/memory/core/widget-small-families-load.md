---
name: widget-small-families-load
description: How the order, cart and checkout lists, the part forms and the layout gallery's starters are loaded since functions.php no longer names them, and what it saved
module: widgets_lists_order, widgets_lists_cart, widgets_lists_checkout, widgets_lists_sources, widgets_parts_forms, widgets_starters, widgets_gallery
---

## Who loads these files?
- `pg_widget_load()` (`includes/fn/widget_load.php`), a family of one file each; the caller names it before the first line that names one of its functions, inside the function that needs it.

| Family | File | Asked by |
|---|---|---|
| `order_lists` | `widgets_lists_order.php` | the order view and My Account with a list, `view_order.php`, `print_order.php`, the Site API's order days (`storefront_account.php`) |
| `cart_lists` | `widgets_lists_cart.php` | cart, cart link, express order, order preview, order view, `checkout_lists` |
| `checkout_lists` | `widgets_lists_checkout.php` | express order, Shipping Method |
| `part_forms` | `widgets_parts_forms.php` | the order view's cancel and return forms, the cart's product form |
| `list_sources` | `widgets_lists_sources.php` | `pg_sw_list_sources()` |
| `gallery`, `starters` | `widgets_gallery.php`, `widgets_starters.php` | the layout gallery (`panel/shared_component.php`), Clean up design (`design_cleanup_list.php`), the cart's shipping row; the templates by `template` |

## Why do the lists' names stand in a file of their own?
- `pg_sw_list_sources()` is asked by every page with a list of any kind, a menu's or a catalog's too. With the names beside the readers such a page would bring the order, cart and checkout files back.

## Which load does the reader of the code not see?
- `pg_sw_default_part_tokens()` and its like name a part's function in a list of pairs, which `tests/functions_manifest_load_test.php` takes for a mere word. `pg_sw_default_parts_apply()` loads `part_forms` for the kinds `order_view` and `shopping_cart` before it calls them. A part in another file needs its load there; `test_every_default_part_is_built_in_a_process_of_its_own` builds each.

## What did it save?
Measured 2026-12-27 (#22251), MB without OPcache. The bare loads at CI's path, before → after:

| Load | 7.1 | 8.6 |
|---|---|---|
| visitor's page | 75.1 → 74.1 | 70.6 → 69.6 |
| panel screen | 80.2 → 79.2 | 77.7 → 76.7 |
| general job, nothing due | 81.1 → 80.0 | 78.5 → 77.5 |
| Site API call | 131.7 → 130.6 | 124.8 → 123.9 |

A whole request on a sandbox, memory in use at its end, on 8.6:

| Page | before → after |
|---|---|
| no list on it | 69.9 → 68.9 |
| a mini cart in the header (`cart_lists`) | 76.9 → 76.2 |
| cart (`cart_lists`, `part_forms`) | 78.9 → 78.3 |

- An order's page brings every file of the order's lists and forms back and costs what it did.

## How is it proved?
- `tests/widget_load_test.php`: the order view, the cart and the parts, each in a process that has what `functions.php` loads.
- Two sandboxes on the same rows with trees that hold every list (`pg_sw_kind_lists()`), on 7.1 and 8.6: the same answers.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/widget-families-left.md
