---
name: product-page-empty-tabs
description: Designed product page: tabs without content are not shown (pages saved earlier, a variant without details, a tab set with nothing left); the link to the shop when the product is gone
module: widgets_catalog, widgets_finish
---

## Which tabs of a designed product page are shown?
- Only those with content, and the first of them is the open one. Details goes with a product without details ([[widget-hide-if-empty]]), Checkout Options with a store without payment methods ([[catalog-item-checkout-options-tab]]), Reviews with a comments block that draws nothing ([[comments-block-product-page]]).

## What about pages saved before the Details pane was marked?
- They are corrected when they are drawn, the saved layout is not changed: `_pg_civ_mark_details_pane()` gives `pg-hide-if-empty` to a pane of the starter (id `civtab_…`) that holds one element and that element is bound to `__details`.
- A pane with anything else in it, or one made by hand, is left alone: "Hide when empty" on the pane does the same there.

## What about a set with a variant picker?
- A variant may bring details later, so the empty pane waits (`data-pg-empty-wait`). Its tab waits with it, hidden, and the first tab with content opens. Before, the page opened on the empty box.
- `pg_civ_variants.js` (`settleTabs()`) shows the tab once a variant has details and hides it again after; the tab the visitor has open stays open unless it is the one that goes.

## What is left when every tab goes?
- Nothing: the menu, the frame and the element around them that held only the two (its margin stayed before). Both paths do it: the tree (`_pg_civ_drop_frames()`) and the markup (`pg_sw_finish_drop_tabs()`). While a variant may still fill a tab, the menu and the frame wait hidden instead.

## What does the page say when the product is gone or switched off?
- The widget's own message, then "Continue Shopping" to the shop page, or "Visit the site" without one: `pg_catalog_item_gone_link_html()`, the classic page's link ([[mail-link-thing-gone]]).

Tests: `tests/product_page_empty_tabs_test.php`, `tests/widget_finish_tabs_test.php`.
