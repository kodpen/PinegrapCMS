---
name: product-form-uploads-hunt
description: Bug hunt of product form file uploads (2026-12-11): the field's checks, the cart saves, get_file.php's door, the sweep, order readers, API and CSV; what was fixed and what read clean
module: product_form_uploads
---

## What was read?
- `includes/fn/product_form_uploads.php`, `cart_action.php`, `shopping_cart.php`, `express_order.php`, the product block of `get_file.php`, the field editor's upload rule (`includes/forms/field_form.php`, `add_field.php`, `edit_field.php`), the order readers in `includes/fn/content.php`, the API's order answers and the orders CSV.
- Work under way: this file is completed when the hunt's PR is ready.

Related: commerce/product-form-uploads.md
