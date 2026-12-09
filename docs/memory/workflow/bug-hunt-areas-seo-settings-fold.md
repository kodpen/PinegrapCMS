---
name: bug-hunt-areas-seo-settings-fold
description: Bug hunt of Site Settings › SEO's folded rows (2026-12-09): a noindex home page, a site icon not shown and Merchant blocks printed one at a time now told; what read clean
module: seo_settings_fold
---

## What did the hunt read?
- `includes/fn/seo_settings_fold.php`, `includes/fn/seo_settings_open.php`, `includes/settings/seo.php`, the SEO lines of `includes/settings/prep.php`, `includes/settings/fold.php`; against `get_robots.txt.php`, `pg_robots_txt_content()`, `pg_site_icon_page_head()`, `pg_product_merchant_jsonld_parts()`, the go-live check (`launch_journey.php`). Test: `tests/settings_seo_fold_test.php`.

## What did it fix?
- Search engines said all was well while the home page said noindex; the go-live check calls that a blocker. The row now says "The home page asks search engines to stay away", pill Home page hidden, and opens first (after a closed robots.txt).
- Site icon said "Site icon chosen" while the site linked no icon: the file was gone from Files or its PNG sizes could not be drawn (a picture replaced in Files fails with no save to say so). The row says why (`pg_site_icon_error_text()`), pill Not shown.
- Structured data named the Google Merchant facts only when shipping and returns were both filled; each block is printed alone, so the row now says shipping or returns alone too (`pg_seo_fold_merchant_told()`, which replaces `pg_seo_fold_merchant_filled()`).

## What read clean?
- The robots.txt closed test (PHP and the card's script agree, comments and other crawlers' groups ignored); served robots.txt is the same operator text. Every line and pill is translated. The rows' order, names and icons match `ui/settings-seo.md`. The SEO pane has no part a manager may not see: one gate for the pane.
- The share card line (on, off, not drawn), the AI crawlers line (training follows the switch the firewall reads; before the column, refused as the line says), the code folds' line counts and the Block All Search Engines button's count.

## What was left, and why?
- The AI crawlers line names assistants, not the AI search switch: incomplete, not wrong. A default share image whose file is gone is not checked: the Open Graph resolver is outside this area.
