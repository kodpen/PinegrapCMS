---
name: design-template-shop-answer
description: How a template file asks for the shop (pg_design_template_shop_on(), never ECOMMERCE), so a template opened with the shop off carries its shop links; the staff photo's 64 x 64
module: design_template_shop
---

## How does a template file ask whether there is a shop?
- `pg_design_template_shop_on()` (`includes/fn/design_template_shop.php`), never `ECOMMERCE`. It says yes on a site whose shop is on, and while a template is read for a user whose Publish switches the shop on.
- What depends on it: the footer's shop links (gift cards, favourites, Track Your Shipment, memberships) and My Account's Favourites and Address Book.

## Why was it added?
- A template file is read before anyone is known to open it, so its `ECOMMERCE` was the site as it is. A template opened with the shop off lost those links for good, although its Publish switched the shop on (#17595).

## Where does the answer change?
- `pg_design_template_prepare()` passes the template through `pg_design_template_opened($tpl, $user)`: a shipped template whose need is met by its own `features` ([[design-template-feature-requirements]]) is read once more inside `pg_design_template_shop_on($read)`. `pg_design_template_install()` opens through the same function.
- Everything else reads the site as it is: previews, galleries, a site kit, a capability, a role 3 user, a template without `commerce`. A template made from a design is stored whole and is never read again.
- The answer goes back when the file has been read, also when it throws.

## Which size has the staff directory's photo?
- `array('width' => '64', 'height' => '64')` on `$optional_image('photo', 'full_name', …)`; the helper takes the attributes last (`$extra`). Without them a photo that is not square was drawn at its own size as an oval (#17766).
- A team list elsewhere (Hello Pinegrap's About page, 96) may take another size, as a square.

## What is left?
- Launch and Ski Resort still read `ECOMMERCE` and have no photo size; Marina's photo has none. Both tests name them; a template that is finished leaves the list.

## What tests it?
- `tests/design_template_shop_answer_test.php`, `tests/design_template_staff_photo_test.php`.

Related: docs/memory/designer/design-template-feature-requirements.md, docs/memory/designer/design-templates-file-format.md
