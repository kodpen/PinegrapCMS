---
name: look-marketplace-ranks
description: SH10 (#9755): the Marketplaces and Marketplace Products screens' button ranks (one fill per view, one quiet rank per card) and their views and filter rows as link segments
---

## Which button is filled on the Marketplace screens?
- Marketplaces (`marketplace_settings.php`): only the toolbar's Connect a Marketplace. The Connect dialog (Connect) and the Settings drawer (Save) each have their own fill beside a ghost Cancel.
- Marketplace Products (`marketplace_products.php`): each view's hero action, one per view: Read products (catalogue), Send all now (Products in this shop), Fetch categories (Listings). Accept all sure ones is quiet. The Attributes dialog's Save is its fill.

## What rank do card and row actions take?
- One rank, the same on every card, row and the status column: `pg-button pg-button-quiet pg-button-sm`, whatever the row's state (Accept, Pick a product, Not sold here, Remove match, Change code, Attributes, List on the marketplace…). Settings and Test connection in the status column are quiet too; Settings was a second fill before.
- Destructive ones are `pg-button-danger pg-button-sm`: Remove webhook, Send rejection, Remove them (stale matches), the drawer's Delete.
- The sticky bulk bar: quiet small actions, Clear as `pg-button-ghost pg-button-sm`. The inline code edit: Save quiet small, Cancel ghost small (`assets/js/marketplace_products.js`).
- Pager arrows and the search submit are `.pg-icon-button`. Icons inside a `.pg-button` carry no `me-*`: the button's gap spaces them.

## How are the views and filters drawn?
- The views (Catalogue on …, Products in this shop, Listings) and the three filter rows are `nav.pg-seg.pg-list-seg` with `a.pg-seg-item` (`is-active`, `aria-current="true"`), the count as `.pg-seg-count` keeping `data-mp-count` for the script. They scroll sideways on a phone. `tests/returns_commission_names_test.php` counts the three filter rows.

## How does the Matched products card's header fit a phone?
- Its links to Marketplace Products (Products in this shop; Match in bulk with pictures, Listings, Repricing where the marketplace and the site have them) come from one list, `pg_marketplace_map_links()` (`includes/fn/marketplace_status.php`).
- From 576 px they are quiet small buttons beside Send all now (`d-none sm:d-contents`, so they wrap with it); under 576 px they are the "More actions" `⋯` menu (`pg-menu-wrap sm:d-none`). The header is then the title and one row: Send all now and `⋯`. ES5 (#15187); `tests/marketplace_map_card_header_test.php`.
- Left: at 1440 px the five buttons do not fit beside the title in the 8-column form column and stand on a second row; at 834 px the fifth wraps. Not verified: a marketplace with only "Products in this shop" (the menu then holds that one link; the pure test covers its list).
- The status column's count list is SH2's recipe.

Related: docs/memory/ui/look-shared-buttons.md, docs/memory/ui/look-list-title-settings-tile.md
