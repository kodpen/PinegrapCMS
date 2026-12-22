---
name: design-template-restaurant-pages
description: Restaurant template 2.0.0: home, tasting menus, chef's table and reservation on the Restaurant blocks, motion on the menu, events, wine and private dining; builders, limits, test
---

## Which builders draw the blocks?
- Version 2.0.0 (`restaurant-1` #8878 family, then its pages, #13941): rules ship through `pg_design_template_user_styles(array('restaurant-hero', 'restaurant-tasting', 'restaurant-counter', 'locations-map'), $restaurant_css)`, ahead of the `prt-` rules ([[designer-blocks-restaurant]]).
- `parts.php`: `$fx`, `$rise($node, $stagger = 90)` (slide-up on view), `$fade_in` (fade on view, 700 ms); `$rt_hero()`, `$rt_tasting($key, $id, $topics, $class)`, `$rt_counter($id, $topics, $book, $class)`, each drawing the block's structure and classes with the section labelled as the palette names it (Restaurant (Evening Hero) …); `$rt_time()` a `<time>` with `datetime`.
- `$tastings` entries carry `wines`, one wine of the list per course (the menu card prints it under the course).

## What does each page hold?
- Home: evening hero (dark band; slip times from `$sittings['dinner']`; a round plate whose caption names no dish), From the Menu, the Seasons Menu card (`rt-home-tasting`), the chef's counter (`rt-home-chefs-table`, books `{{page:book_online}}`), `$private_band()` (parallax cellar picture beside the three rooms with seats, each opening the enquiry with `?room=`, `rt-home-private`), events, guest stories, journal. The figures row and both story bands left the home; `about` keeps the figures.
- Tasting: the Seasons Menu card (`rt-tasting`), the other two menus as cards (`rt-tasting-more`), Good to Know, How the evening goes. Every menu is still one reserve link on the page.
- Chef's table (`book_online`): the counter (`rt-chefs-evening`) whose button goes to `#rt-chefs-table`, the booking card under it.
- Reserve: the aside's chef's table box became the sittings slip (`pg-restaurant-slip`): lunch and dinner first and last table and the kitchen's close as `<time>`s, then the chef's table link.
- Menu: diet key fades, tabs slide up one by one, courses fade; events list rises; wine groups fade in; private dining's rooms, occasions and steps rise.

## What could the editor not do?
- The page's slip and sittings are page content written from `$sittings`; a changed hour is edited by hand on each page.
- The hero moves on load: on the canvas it shows only with Play.
- The template preview leaves out `book_online` (it holds the booking starter), so the chef's table page is seen only on a published site.

## How is it tested?
- `test_restaurant_assembly_pages_on_restaurant_blocks` (`tests/design_template_restaurant_assembly_test.php`): version, every `pg-restaurant-` class's rule ships, interactions kept by `pg_fx_normalize()`, one `h1` and motion per page, the block labels, the home's search ids and slip times, a wine of the list per course, six hidden seats, the sittings on reserve.

Related: docs/memory/designer/design-template-restaurant.md, docs/memory/designer/design-template-own-look.md
