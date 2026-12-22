---
name: design-template-member-gift-features
description: Gym 1.3.0, Charity 1.3.0, Magazine 1.5.0, Travel 2.1.0: plans and gifts listed from the shop, gift cards, monthly gift, event calendar, map of places, ad zone, latest letters; the traps met
---

## What did each template get?
- Gym: the plan cards of home, plans and memberships list the shop's Memberships group (`home_plans`, `plan_catalog`, `membership_catalog`); gift cards `GYM-GIFT-MONTH` and `GYM-GIFT-SEASON` under the memberships; a map on Getting Here (`location`).
- Charity: Donate lists the Donate group (`CH-GENERAL`, the monthly `CH-GENERAL-MONTHLY`, a gift per campaign); Our Work lists each cause's campaigns (`work_<cause>`); pages `event_calendar` and `calendar_event` with the `events` key; a map on the contact page.
- Magazine: the Subscribe page's plan cards draw the product's own name, price and button (`subscribe_<plan>`); the home page has an ad zone (`home_ads`) and the latest letters (`home_letters`).
- Travel: `features` (`commerce`, `forms`); it had the listing already.
- All four: the old or lowest recent price stands under the price (`__reference_label`, `__reference_price`), hidden while empty. Why: hand-drawn cards did not follow the shop's prices.

## How does the map get its places?
- The palette's "Map of places" block reads the page's first form list, a staff collection (Gym Places, Places) filled from the page `place_entry`, linked from the staff page. Until Site Settings, Features, Maps is on and the visitor allows it, there is no live map; the cards stand either way.
- The map script puts its tools row right under the search box, so the box carries `mb-2`.

## Why does the magazine's ad zone stay empty on a new site?
- It reads the ad region named `magazine_home`. The template makes none: the site's owner adds one with that name, or the template names one of its own ([[design-template-ads-and-queue]]; a new name takes no underscore). The band is not drawn until it has an ad (`has_ads`).

## Which traps were met?
- A catalog listing draws a pager when its group holds more products than `items_per_page`, unless its `pagination` is `false` ([[widget-list-paging-catalog-search]]). The gym's home shows every plan.
- `recent_limit` of the recent comments widget takes 3, 4, 5, 6, 10, 20 or 50; another number falls back to 5 without a word.
- A comments widget in the `recent` mode is the kind `comments_recent`: tests that list a template's comments widgets count it.

## Which tests cover it?
- `tests/design_template_member_gift_features_test.php`; the four templates' own tests; `design_template_widget_map_test.php`, whose list of known hand-drawn cards lost these templates' entries.
