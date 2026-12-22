---
name: design-template-courses-shop
description: Online Courses template 1.4.0: course cards, lines and buy boxes drawn by the shop, reviews with stars and questions, Favourites, gift cards, the monthly membership, what stays without the shop
---

## Where do the course names and prices on the pages come from?
- From the products (`shop.php`). Each course is the one product of its group `courses_<key>`, so a `catalog_listing` with `max_results` 1 draws it: `course_card_<key>` (home, courses), `course_line_<key>` (pricing, instructors), `buy_<key>` (the course page's enrol card). A card's and a line's `page` is `course_<key>`, the page it leads to: a site taking only some pages (`pg_site_capability_template()`) gets no card without its course page and product group.
- Why one widget a course: a listing's card can link only to the product page; its own widget gives each card the fixed link to its course page (`{{page:course_<key>}}`), its picture, subject, level and length.
- Before 1.4.0 the names and prices were typed on six pages and kept the old value when the operator changed the product; the template left the widget map test's list (11 entries, [[design-template-widget-map-test]]).
- Every price has the reference price line under it ([[design-template-shop-reference-track]]). The price's size is on the price itself, not on the box: `small` is in `em`, so inside a large box the line printed large.
- My Courses lists the classrooms by their page's name ("<course>: Classroom") as plain cards: they are also followed on an enrolment, without the shop.

## What else did 1.4.0 add?
- Product page: `product_reviews` (stars, buyers only) and `product_questions` under the product; `comments` without `email_page`, as in the shop templates ([[comments-widget-product-page]]). The buy box links it ("Reviews and questions") and shows the average once there is one. The course page itself cannot hold them: both threads need a product address.
- Favourites: page `favourites` (`wishlist`), the heart in the buy box, the footer and My Account links only while the shop is on.
- Gift cards: group `course_gift_cards` (`COURSES-GIFT-50`, `COURSES-GIFT-100`), a section of the pricing page (`#gift-cards`) and a footer link while the shop is on.
- `COURSES-MEMBERSHIP-MONTHLY`: `recurring` Monthly, `membership_days` 31, listed with the yearly one by `buy_membership`; My Account shows "My Subscriptions".
- Product breadcrumb starts at "Courses" (`catalog_root_label`).

## What was left out?
- A course bundle: the catalog key cannot make a bundle's contents (`commerce/product-bundles.md`). The guest parcel lookup: nothing the school sells is shipped.

## What does a site without the shop show?
- No card, price or buy box. Each subject on the courses page keeps its "Syllabus and free lesson" link, so every course page is reached, and the enrolment request works.

## How does a preview draw these widgets?
- `_pg_tpl_preview_tree()` repeats a listing's card up to its `max_results`, three at most; before, a buy box was drawn three times.

## What was opened (2026-12-21)?
- Published on a sandbox with Events and Salon; a buyer's review with stars, a question, a favourite, a course and the monthly membership in one cart. Staff may post a review without buying, but the thread lists only buyers'.
- Home, courses, a course, pricing and instructors in three palettes and two looks, light and dark, 1440 and 390 px: `pg_contrast.js` clean.

## Which tests cover it?
- `test_courses_pages_sell_through_the_shop`, `test_courses_preview_draws_one_buy_box`, `test_courses_shop_sells_courses_and_membership` in `tests/design_template_courses_test.php`.

Related: docs/memory/designer/design-template-courses.md, docs/memory/designer/design-template-courses-pages.md
