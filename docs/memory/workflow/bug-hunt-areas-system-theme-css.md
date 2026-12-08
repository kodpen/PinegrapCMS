---
name: bug-hunt-areas-system-theme-css
description: The bug hunt of building a system theme's CSS (generate_system_theme_css.php, 2026-12-08): px fields typed with a unit, ad region rules leaking between regions, button hover selectors, what read clean
module: designer
---

## Which area did the hunt read?
- `generate_system_theme_css.php` and what it calls in `includes/fn/designer.php`: `get_google_font_families()`, `color_tint()`, `prepare_module_selector()`, `output_css_properties()`; the rule reads in `theme_designer.php` and the upgrade in `install/index.php`.

## What happens to a px field typed with its unit?
- Border Size, the four corner radii, the shadow offsets and blur, and the ad region's previous & next button offsets are text fields with "px" beside them. A value typed as "5px" was written as `5pxpx`, which the browser drops with the whole declaration: the border, corner or shadow disappeared.
- Now `pg_theme_css_px()` (`includes/fn/designer.php`) adds "px" only to a bare number and keeps a value typed with a unit ("5px", "0.2em") as typed.
- An unset corner radius (rules from a short CSV) no longer prints `border-…-radius: px;`.

## What leaked between ad regions?
- The ad region loop kept the menu item hover rules of the region before: a second ad region with no Menu Item Hover rules took the first region's hover colours. Each region now starts empty.
- The ad menu item `:focus` selector had a space (`#software_ad_region_x .software_ad_region_dynamic`), so it never matched and keyboard focus showed no hover look.

## Which button hover rules were missing?
- `input.software_input_submit_tiny_secondary` (the cart's remove "x", My Account's "Convert to store credit") had no hover or focus rule: the selectors named only `a.` elements. `.software_button_small_primary` and `…_secondary` listed `:focus` twice and no `:hover`.
- Test: `tests/system_theme_css_test.php`.

## What read clean or was left?
- Read clean: the Google `@import` built first, names with spaces as `+`, the Google marker font stripped from every font stack; the area order; `color_tint()` always six digits; sparse rules quiet (`theme_file_names_test.php`).
- Left: a value with `;` or `}` goes into the CSS as typed. Only a Designer reaches the theme designer and the CSV import, and a Designer writes any CSS through Advanced Styling and Edit CSS, so it is no privilege gap; the preview's `</style>` is defused by `pg_style_tag_css()`.
- Left: an amount typed with its unit in the amount + unit fields (width, margins, padding) is joined in `prepare_theme_designer_post_data()` (`theme_designer.php`), outside this area.
- Left: a cleared menu item margin in the preview prints `margin-left: ;`, which the browser drops; no visible change.
