---
name: ads-ad-regions-hunt
description: The bug hunts in Ads and ad regions (2026-12-04, 2026-12-18): what was fixed, what was read clean, the issue opened, what is left
---

## Which area was it?
- Hunted 2026-12-04 and again 2026-12-18 ("[iş] Bug hunt — Ads and Ad Regions"); the second hunt's finds are under "What did the second hunt fix?".
- The Ads screens (`view_ads.php`, `add_ad.php`, `edit_ad.php`, `includes/forms/ad_form.php`), the ad region screens and the list's quick edit (`add_ad_region.php`, `edit_ad_region.php`, `includes/forms/ad_region_form.php`, `includes/fn/region_list.php`), `includes/fn/ads.php`, the Ad Region widget (`includes/fn/widgets_ad_region.php`), the classic `<ad>` tag (`get_page_content.php`), the API (`includes/api/resources/design_ads.php`), rights and the picture's file usage.

## What was fixed?
- An ad's caption is rich text with pictures and links, but only its content was read: a picture only in the caption answered "not used" in the file's Where used, was listed by the designer's Clean up (whose Remove would delete it), and Find and Replace never searched the caption. All three read content and caption now (`file-manager-where-used.md`, Clean up's `pg_cleanup_text_sources()`, `find-and-replace-architecture.md`).
- A page's Where used read no ad, so renaming a page broke an ad's link silently. It lists the ads whose content or caption links to the page (`file-manager-page-where-used.md`).
- The Ad Region widget turned every second when autoplay was on and Interval blank (stored 0): `pg_aw_rotation()` gives five seconds then (`designer/ad-region-widget.md`).

## What did the second hunt fix?
- Edit Ad saved or deleted from a site page's edit chip (a `send_to` back to the page) kept its liveform in the session. The next Edit Ad screen, for any ad, drew that ad's name, content, region and sort order instead of its own, and a Save wrote them into it. Both `send_to` paths now call `remove_form()`, and the screen draws a kept form only when `pg_ad_form_session_is_for()` says it was posted for the ad opened (`includes/forms/ad_form.php`).
- Edit Ad and Edit Ad Region opened with `send_to[]=…` in the address stopped with a PHP 8 TypeError in `h()`; the hidden `send_to` takes a string only and the hidden `id` prints the `$id` checked at the top.
- Tests: `tests/ad_form_test.php`.

## Which issue was opened?
- #13199: the classic dynamic `<ad>` region with a blank Interval started a 0 ms timer and flickered; fixed after the hunt (`designer/ad-region-interval-default.md`).

## What was read and found clean?
- Rights: a user role (3) reaches the list, create and edit only with a granted region; picks, quick edits and moves stay inside its regions; edit and delete check the ad's current region. Ad regions: designers create, rename and delete; managers and granted users change behaviour only.
- Forms: name length and uniqueness, a deleted region, sort order and the behaviour numbers are checked on the screens, the list's quick edit and the API alike; a refused save keeps the typed values; edit saves the checked `$id`.
- Site: no region, no ads, one ad, many ads (sort order, shuffled when none has one) and a region placed twice; the ad's markup is raw by design, its name and label escaped; the edit chip only for those who may edit.
- API: `sort_order` 0–9999, `label` 255, names 100, behaviour through the screen's checks; answers only stored columns.

## What is left?
- The widget's carousel keeps autoplaying under reduced motion and has no pause button (Bootstrap pauses on hover only); a fix needs a site script, not decided.
- Renaming an ad region leaves widgets and `<ad>` tags that name it showing nothing, and that stays: nothing is built for a rename of a menu or a region (owner, `workflow/decisions-made-product-222.md`). Deleting one does the same, and that stays too: no region kind warns about placements (owner, `workflow/decisions-made-product-227.md`).
- A renamed file is not rewritten in any content (ads included), as `file-manager-where-used.md` says.
