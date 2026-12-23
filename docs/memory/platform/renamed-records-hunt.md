---
name: renamed-records-hunt
description: Bug hunt (2026-12-23) of a page, product, category, file, form, offer code or contact group renamed: what was fixed, read clean, left
---

## What was fixed?
- A page's name in widget settings, promoted search results, the Cookie Policy Address and Canonical Address: `page-rename-follow.md`.
- A picture renamed in the File Manager, its file window or All Design Files left products and product groups without their cover and gallery photos: `ui/site-picture-rename.md`.
- A shared form's name changed on Edit Page, the Page Type pane or the Pages list renamed that page alone: `designer/custom-form-shared-name.md`.

## What was read clean?
- Kept by id, nothing to follow: experiment goals, lead score pages, the Workspace folder, flows' form pages, form confirmation pages, referral offers, menu items that choose a page.
- Marketplace listings keep their own `remote_code`. The API renames no page and no file.
- An offer code: key codes and WhatsApp templates follow, orders keep the code they used (`ui/offer-code-key-codes.md`).

## What was left?
- The old address of a product and a product group stays a 404 (`/<catalog>/<old>`, `/<detail page>/<old>`), the owner 2026-12-23. Edit Product and Edit Product Group say so under Catalog Name, and name the way out: a 301 short link named like the old address, one for each page that shows it (tried, it answers). The subject is closed: a table of old names for products and groups is not proposed again. Records keep theirs (`record-rename-address.md`).
- Checkout looks the contact group up by the name "Orders" (`express_order.php`, `billing_information.php`, `submit_order.php`): renamed, the next order makes a new one.

Related: docs/memory/platform/page-rename-redirect.md, docs/memory/ui/catalog-rename-live-row.md
