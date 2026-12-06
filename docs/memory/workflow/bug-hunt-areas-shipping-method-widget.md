---
name: bug-hunt-areas-shipping-method-widget
description: Bug hunt of the Shipping Method system widget (2026-12-06): recipient address district and country name, widget flags inside a method row; what read clean
module: widgets_shipping_method
---

## What was the area?
- The Shipping Method system widget (`includes/fn/widgets_shipping_method.php`, kind `shipping_method`), the second step of the classic checkout: the `?ship_to_id=` recipient gate, the methods from `get_shipping_methods()`, the chosen radio, the prices, the items section, the post to `shipping_method.php`. Hunted in the PR titled "[iş] Bug hunt: Shipping Method widget".
- Read only to compare: the classic page `get_shipping_method.php`, the handler `shipping_method.php`, `get_shipping_methods()` in `shipping.php`.

## What did it fix? (its PR lists each with file and line)
- The recipient's address left out the district (Turkish İlçe) the shipping address step stores: `pg_sm_address_lines()` builds the city line with `_pg_sw_list_order_city_line()`, "34710 Kadıköy İstanbul", the district dropped when it repeats the city, as the order documents print it.
- The country was the `countries` table's English name ("Turkey") on a Turkish page: it is `pg_geo_country_label_site()` ("Türkiye"), as the order summary and the legal documents name it.
- A block inside a method row bound to a widget flag (`has_arrival_date`, `is_multi_recipient`, `has_several_shipping_methods` …) was dropped in every row, because the row pass knew only `shipping_method_discounted`: each row now gets `pg_sm_row_flags()`, the widget's flags plus its own.

## What read clean?
- The recipient refusals (same as the shipping address widget), `pg_sm_chosen_method()`, the prices (the widget runs inside `pg_market_cart_drawn()`, so a market cart's amounts are not converted twice), the form's token and hidden fields, the restricted item's remove link, the next page fallback.
- The site's "no shipping methods" message replacing an arrival-date answer of `get_shipping_methods()` is the classic page's behaviour too, so it was left.
