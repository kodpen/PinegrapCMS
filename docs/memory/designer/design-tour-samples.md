---
name: design-tour-samples
description: What a template preview draws in lists (its own sample products and records, one row each), on the sign-in pages and for Add to Cart
module: design_preview_samples
---

## What does a list's row show in a template's preview?
- The template's own samples, one row each (#18925): the products of `catalog.groups.<key>.products` for a `catalog_listing`, the form page's `sample_records` for a `form_list_view`, with the list's order, filters and `max_results`. Before, one card was repeated three times and read as a broken list (#18919).
- Three rows at most, never more than there are samples. A list with no matching sample (Google reviews, recent comments, search results, a form without `sample_records`) draws its card once, in the words the template wrote: an empty message would hide the design.
- `_pg_tpl_preview_context()` picks the rows, `_pg_tpl_preview_bind()` turns a node's bindings (text, href, src, alt, `show_if`, `__ref`, date formats, `^^field^^` in an attribute) into the row's values. A token no sample carries (views, replies) keeps the written words; a form field a record leaves out is empty, as on the site.
- A filter on an address value or on a count the site keeps lets every sample through.
- Product pictures shipped beside a template go in as `data:` addresses: those files have no address of their own.
- No database and no site constant is needed: the installer draws the same. There `DATE_FORMAT` is not defined, so a relative date is drawn as a date.

## Which account pages are in the tour?
- Sign in, register, forgotten password (`pg_design_template_visitor_pages()`), in the page list's Account group; the header's Sign In and Register open them. `pg_design_template_preview_pages()` stays without them: they are out of the site map.
- Their layouts are `'tree' => 'starter'`, built by the editor's JavaScript, so `_pg_tpl_preview_starter_tree()` is the PHP twin of those three cases of `_buildStarterTree()`. Changing one means changing the other: `tests/design_preview_samples_test.php` runs the editor's in Node and compares.

## What does Add to Cart do in a preview?
- It opens the template's cart page when the cart has a layout of its own (`pg_design_template_cart_page()`), else a line says the preview takes no order. Every shipped template leaves the cart to the editor, so all of them show the line.
- Nothing is submitted: `_pg_tpl_preview_foot()` (`design_preview_forms.php`) stops every submit, and the frame keeps `sandbox="allow-scripts"`. What a form's button says: [[design-preview-forms]].

## Why does a link in the tour not open by itself?
- A page in a frame without `allow-same-origin` has an opaque origin: a page it opens gets no session cookie, and `design_preview.php` answered "Access denied" to every link pressed in the panel's tour. The page now asks the tour (`{pgDesignPreviewOpen: key}`), which opens only a key of its list ([[design-tour-page]]).

Related: docs/memory/designer/design-tour-page.md, docs/memory/designer/design-preview-address.md
