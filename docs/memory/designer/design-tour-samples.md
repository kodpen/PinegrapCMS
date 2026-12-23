---
name: design-tour-samples
description: What a template preview draws in lists (its own sample products and records, one row each), on the sign-in pages and for Add to Cart
module: design_previews
---

## What does a list's row show in a template's preview?
- The template's own samples, one row each: the products of `shop_groups` for a catalog widget, the form's `sample_records` for a record list. The values go into the row's bindings; no database is read, so the installer draws the same.
- A list never draws more rows than it has samples (nor than its `max_results`, nor than three): three equal cards read as a broken list (#18919).
- A list the template ships no samples for draws its card once.

## Which account pages are in the tour?
- Sign in, register and forgotten password, after the template's public pages; the header's Sign In and Register open them. Their layouts are `'tree' => 'starter'`, built by the editor's JavaScript, so the preview draws its own plain form for them.

## What does Add to Cart do in a preview?
- It opens the template's cart page when the preview can draw one, else a translated line says that a preview takes no order.
- Nothing is submitted from a preview: every form is held, and the tour's frame keeps `sandbox="allow-scripts"`.

Related: docs/memory/designer/design-tour-page.md, docs/memory/designer/design-preview-address.md
