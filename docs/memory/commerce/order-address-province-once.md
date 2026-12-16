---
name: order-address-province-once
description: The order documents write a province named like its city once, compared the Turkish way (pg_order_view_same_place()); the symptom "09100 AYDIN Aydın" it fixed
module: order_view
---

## When is the province left out of an order address's city line?
- When it names the same place as the city: `pg_order_view_same_place($state, $city)` (`includes/fn/order_view.php`, pure) folds both with `pg_list_search_fold()` (İ, I and ı are one letter) and drops the spaces. An empty province never matches.
- The same helper decides a district that repeats the city (`pg_order_view_district()`).

## Which documents use it?
- The Order Summary widget and its lists (`_pg_sw_list_order_city_line()`), the order's billing tokens (`__billing_full_address` in `includes/fn/widgets.php`), the legal documents and the printed order documents (`pg_legal_document_city_line()`).

## What was the symptom?
- The province check used `mb_strtolower()`, which turns "I" into "i" and "İ" into "i" plus a combining dot. A customer who typed the city in capitals ("AYDIN", "IZMIR", "DİYARBAKIR") and picked the province from the list ("Aydın", "İzmir", "Diyarbakır") got both on the receipt, the contract and the e-mail: "09100 AYDIN Aydın". Test: `tests/order_address_state_repeats_city_test.php`.
