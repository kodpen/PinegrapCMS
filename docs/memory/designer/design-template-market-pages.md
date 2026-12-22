---
name: design-template-market-pages
description: Marketplace template 1.2.0 (market-2): home, sell page and maker page on the Marketplace block family, the motion, the sandbox theme check, the test
---

## What does the home page show now?
- Opens on the Makers' Hero (`market-hero` structure, layer "Marketplace Hero"): eyebrow, one `h1`, lead, the search box `mk-hero-search`, Shop by category (`btn-primary`) and Meet the makers (`btn-secondary`), "Browse" and the five categories as icon links to `{{page:categories}}#category-<key>`. Beside it the collage of three featured pieces (clay, silver, ink), each tagged with maker and city, and the one-cart note.
- 1.3.1: labels never stand on a word the panel uses for something else: "Browse by category", "Customer reviews", "Apply to sell" (alone, "Browse" is a file button, "Reviews" an approval and "Apply" a filter's button in Turkish).
- Then the categories, the Maker Spotlight (`market-maker`, grey band): the first featured maker's cover, logo as `pg-market-avatar`, "Maker of the month", name, maker and city, story, facts (Category, Pieces), See the makers (its category's list); beside it its tagline, the `spotlight_pieces` list (three products, the shop's prices) and All Makers.
- Then Shops we love (`home_sellers`), the `home_featured` list (grey band), the One Cart (`market-basket`): the market's four steps as points beside a basket of clay, silver and grove's featured pieces with no prices, then Shops 3, Deliveries 1, Payments 1; its button opens Categories. The product lists: [[design-template-market-listings]]. Then Promises with `google_reviews`, the Journal (grey band), the maker band.
- Removed from the home: the old picture hero and the How it works steps beside the parcel picture (the How it works page keeps them). The `pmk-hero` rule is gone.

## Which other pages changed?
- Sell with us: the hero is the words beside a collage of three other makers (loom, timber, grove); no `bg-primary-subtle` band.
- Maker page (`seller_detail`): the spotlight's card read from the record: cover, logo over its edge, category as eyebrow, `h1` shop name, tagline, facts (Maker, City), story; beside it the Shop Card with the shop button (`shop_url`, hidden when empty) and the one-cart note. With no cover the logo's top is clipped by the card.
- Makers list: the category filter links carry the category icons; the list cards rise.
- Rows rise on categories, gift guide, how it works, about, sell, shop and product pages.

## Where do the blocks' rules come from?
- `pg_design_template_user_styles(array('market-hero', 'market-maker', 'market-basket'), $market_css)`; builders in `parts.php`: `$market_piece`, `$market_collage`, `$market_cart_note`, `$market_facts`, `$market_shop_piece`; motion `$fx`, `$rise`, `$fade_in` (no template JavaScript).
- No block was added or extended: `style_designer_blocks_market.js` is unchanged. The rating stars of `market-maker` are left out: the sample has no real rating.

## What was opened on the sandbox?
- `design_preview.php?template=pinegrap-market&page=<key>&look=<look>&palette=<palette>&still=1`, dark by `data-bs-theme`, reduced motion: home, sell, sellers, categories, how_it_works, about, gift_guide, faq, apply, help in pine, terracotta, sunset × organic, pill × light, dark at 1440 and 390 px (240 loads): no text under its minimum, no sideways scroll, no PHP message or script error, no colour (text, background, border) that stays the same in all three palettes. Nothing to fix.
- `seller` and `shop` answer 404 in the preview; the maker page is covered by the test only.

## Which test covers it?
- `test_market_assembly_pages_on_the_market_blocks` in `tests/design_template_market_assembly_test.php`; `test_market_assembly_follows_the_theme` checks the block rules come from `pg_designer_block_css()`.

Related: docs/memory/designer/design-template-market.md, docs/memory/designer/designer-blocks-market.md
