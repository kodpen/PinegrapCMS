---
name: design-template-boutique-pages
description: Boutique 1.4.0 (boutique-2): the home opens on the Edit Hero, the gift guide places the ring size guide and gift wrapping, motion on home, shop, product, lookbook and gift guide; theme check
---

## What does the home show since 1.4.0?
- It opens on the **Boutique: Edit Hero** (`$edit_hero()`, `boutique-edit`): eyebrow, `h1`, lead, Shop the edit `btn-primary` → `{{page:shop}}`, See the lookbook → `{{page:lookbook}}`; under them "In this edit": four catalog products, one from each category (Moon & Stars Necklace, Heart Clutch, Cat-Eye Sunglasses, Gift Box), each with its category's name and its dollar price, each line opening its category.
- The picture stack is the Jewellery group's picture with the Gifts group's laid over its corner. The old hero (`btn-secondary`, a 4:3 picture) is gone.
- The index's prices are dollar keys in the `95,00 $` form, as in the family; on a Turkish site the cards beside it show the catalog's lira price. `$145.00` was not used: its Turkish is a lira figure (`₺5.499,00`), the product cards' sample.

## What does the gift guide show?
- The tabs, then **Boutique: Ring Size Guide** (`$ring_sizes()`, anchor `bq-ring-sizes`) and **Boutique: Gift Wrapping** (`$gift_wrapping()`), both search sections of the support center.
- The wraps all say "Free" (wrapping is free at the boutique); the box is marked "Most chosen". The parcel lists the card, the care card, sending in a working day and 30 days to change it; Send as a gift opens the shop. The family's "gift receipt" line and "Choose the wrap at checkout" caption are left out: the checkout has no wrap choice.
- The size guide's button is Write to us → `{{page:contact}}` (no free ring sizer is promised). The Service Notes band left the gift guide: the wrapping holds those promises there.
- The wrap pictures are the family's picsum samples; a catalog product's picture has no address a page can name.

## Where is the motion?
- Only `props._fx` (`$fx`, `$rise`, `$listing_in` in the template file); cart, checkout and order stay still.
- Home: the hero's words rise on load, the stack and index fade in; category tiles, the story's figures and the eyewear words rise; every listing fades in.
- Shop: the catalog fades in. Product: reviews and questions fade in. Service Notes rise wherever placed. Lookbook: each band's words rise and its picture fades, Looks 03 and 04 rise, the products fade in. Gift guide: the tab content fades in; the blocks keep their own motion.
- The block rules ship through `pg_design_template_user_styles(array('boutique-edit', 'boutique-wrap', 'boutique-sizes'), $boutique_css)`.

## Which blocks were not placed?
- `store-look` and `store-bundle` ([[designer-blocks-boutique]]): the lookbook keeps its full-width bands and the `lookbook_products` listing; the look's pins would need product pictures with an address.

## What was opened for the theme check?
- `design_preview.php?template=pinegrap-boutique&page=<key>&look=&palette=&still=1`, reduced motion: home, gift_guide, lookbook, about in rosewood, plum, burgundy × elegant, pill × light, dark at 1440 and 390 px (96 loads). `pg_contrast.js` over `main`: no text under its minimum, no sideways scroll, no PHP message, no page error. Shop and product answer 404 in the preview.
- No new fixed colour was found; the hero's button moved from `btn-secondary` to the palette's `btn-primary`.

## How is it tested?
- `tests/design_template_boutique_test.php`, `test_boutique_pages_on_the_boutique_blocks`: version 1.4.0, labels, one `h1`, motion kept by `pg_fx_normalize()`, every `pg-boutique-` rule shipped, widgets on their pages, cart and checkout still, index prices and categories equal the catalog's, six hidden rings, three wraps with one marked, the two search anchors.
