---
name: feature-off-widget-badge
description: The designer badges every system widget of a switched-off site feature (shop, Calendars, Ads, ERP, affiliate program) and its panel says so in one amber line with a link to the switch
module: widgets_catalog
---

## Which widgets does the designer mark while their feature is off?
- `pg_sw_widget_features()` (`includes/fn/widgets_catalog.php`) lists them; its JS twin is `_SD_WIDGET_FEATURE` in `style_designer.src.js` (`tests/widget_feature_off_test.php` compares the two).
- Shop (`ECOMMERCE`): Catalog, Catalog Detail, Favourites, Shopping Cart, Express Order, Cart Link, Order View, Billing Information, Order Form, Order Preview, Shipping Address and Arrival, Shipping Method.
- Calendars (`CALENDARS`): Calendar View, Calendar Event. Ads (`ADS`): Ad Region. ERP (`ERP_ENABLED`): My Invoices. Affiliate program (`AFFILIATE_PROGRAM`): Affiliate Sign Up Form.

## What does the designer show?
- Canvas: the widget's root fades with a badge (`_sdWidgetFeatureOff()`), e.g. "Off — turn Ads on in Features", "Off — turn the ERP on in Accounting", "Off — turn the affiliate program on in Ecommerce".
- Panel, under Content type: one amber line from the real state (`_sdWidgetFeatureOffLine()`), e.g. "Ads is off in Site Settings: this widget draws nothing until it is on."; nothing while the feature is on.
- The line ends with "Open the setting" (new tab) only for a person who may open that Settings category: `pg_sw_feature_setting_links()` over `pg_settings_categories_for($user)`, sent as `sdDesign.siteFlags.feature_links`. Targets: Features › Modules (Calendars, Ads), Ecommerce (shop), Ecommerce › affiliate card, Accounting › Documents (ERP).
- The state comes from `sdDesign.siteFlags`: `calendars`, `ecommerce`, `ads`, `erp`, `affiliate_program` (`includes/designer_screen.php`), the same switches as `pg_sw_site_features()`.

## What does the site do?
- `pg_sw_feature_off()` is the dispatcher's narrow list (calendar widgets, Catalog, Catalog Detail since #17930, Favourites); the other widgets keep their own renderer guards. The affiliate form is still drawn while its program is off, and sending it ends on "The affiliate program is switched off.", which its panel line says.
- Placing a widget never switches a feature on: a site-wide switch is not the page's.

## Why?
- #15190: Ad Region, My Invoices and the shop's checkout widgets drew nothing on the site with nothing said in the designer, or with an info sentence that read the same in every state. Same class as the Comments widget (#15185). The Language Switcher, Booking, Google Reviews and Order Form, which need something set up rather than switched on, are badged the same way (#15191, `setup-missing-widget-badge.md`).

Related: docs/memory/designer/catalog-binding-disabled-no-output.md, docs/memory/designer/setup-missing-widget-badge.md
