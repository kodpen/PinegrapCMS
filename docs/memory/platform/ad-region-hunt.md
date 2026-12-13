---
name: ad-region-hunt
description: Auto dialogs and ad regions bug hunt: the dynamic ad region script's jQuery 3 fade fault and the address fragment rule (software_ad_region_hash_ad()); what read clean
---

## Was the area hunted?
- Yes, 2026-12-13, PR "[iş] Bug hunt — auto dialogs and ad regions": the auto dialog and ad / ad region screens, `get_page_content.php`'s auto dialog and `<ad>` parts, `frontend.src.js` (pop-ups and `software_initialize_dynamic_ad_region()`), the designer's Ad Region widget and the `design_auto_dialogs_*`, `design_ad_regions_*`, `design_ads_*` API handlers.

## What did it fix?
- A fade ad region: `software_fade_ads()` read `software_$.browser.msie` (an IE 7/8 workaround). The site loads jQuery 3.7.1, which has no `$.browser`, so the fade's callback threw before the ad faded in was put on top (`z-index` 1); every ad kept `z-index` 0, and a click on the shown ad reached the transparent ad stacked last. The IE block is gone from both scripts.
- A slide or fade ad region on a page opened with an address fragment that is not one of its ads (`#contact`, `#/route`): the slide region threw on the missing current menu item before its slideshow and buttons were set up; the fade region used the fragment as a jQuery selector (a syntax error on `#/a.b`) or showed no ad. `software_ad_region_hash_ad(hash, hrefs)` takes the fragment only when it is `#software_ad_<id>` and one of the region's menu links; otherwise the region opens on its first ad.
- `frontend.min.js` is hand-patched the same way (it is no `pg_js_bundles()` bundle). Tests: `tests/ad_region_script_test.php` (both scripts; the fragment rule runs in Node).

## What read clean?
- `includes/fn/auto_dialogs.php` (save, page match, cart audience, open settings, content, templates), `includes/forms/auto_dialog_form.php`, `edit_auto_dialog.php`, `view_auto_dialogs.php`; the pop-up script's consent wait, delay, scroll, leave and `popup_memory()`.
- `includes/fn/ads.php`, `edit_ad_region.php`, `view_ads.php` (region counts, filter), the ad list's quick edit (`pg_ad_quick_update()`), the static and dynamic `<ad>` drawing in `get_page_content.php`, `includes/fn/widgets_ad_region.php`.
- `includes/api/resources/design_dialogs_regions.php` (auto dialogs) and `design_ads.php`.

## What was left?
- A dynamic region whose ads mix a sort order with blank ones shows the blank ones first (`ORDER BY sort_order ASC`, blank stored as 0): the old behaviour, not changed without a decision.
- A static region's random ad and a dynamic region's shuffle are drawn into the page, so a page kept by the page cache shows the same pick until it is drawn again.
