---
name: design-template-sample-figures-words
description: Which design template texts name no amount, what the sample bookings offer, words that need the shop, and shared lang keys that read wrong in Turkish
---

# Sample figures and small words of the design templates

## How is a sample price or booking price written?

- As one array per currency (USD, EUR, GBP, TRY): [[design-template-sample-prices]]. A booking takes the price list's array, never a second figure: brewery `$tours`, clinic and salon `$services`, coworking `$spaces` and `$plans`, pharmacy `$checks` and `$services`, photo `$package_prices`, veterinary `$services`, bikeshop `$fit_prices`; Ski Resort builds its services from its lesson prices.
- `tests/design_template_booking_prices_test.php` refuses a bare number in every template: `'price' => 4000` showed $40 on one site and ₺40 on another.

## Which texts name no amount?
- The shop's own promises and the help lines of a record form (#19906): no amount, no currency sign. The Online Store promised "Free shipping on orders over $50" while no such offer comes with it; it says now that orders leave the same working day and that the checkout shows the shipping cost. Test: `tests/design_template_text_amounts_test.php`.
- Sample prices of a menu, a service or a listing stay: they are data ([[design-template-sample-prices]]).
- The budget question of the Mobile App Developer and Portfolio request forms offers words ("A small budget", "I am not sure yet"); the Car Dealership's monthly income is a typed line, not bands with amounts.
- Sites made earlier keep their texts.

## Which services does each of these offer?

- Coworking: The Boardroom and The Huddle Room by the hour. The day pass is a product (`CW-DAYPASS`), no service: the sample services belong to one staff member, so a day booked would close the rooms. "Meeting room" at $25 matched no room card.
- Clinic: Family Medicine, Paediatrics and Cardiology with the length and price of the services page.

## Which words are shared and read wrong?

- `lang('Received')` is "Alınan" (goods), `lang('Sold')` "Satılan" (a count), `lang('Update')` "Güncelle" (a button), `lang('Services')` "Servisler". A status or label takes its own key: `Application received`, `Request received`, `Work sold`, `Campaign update`, `Our Services`.
- A figure in text goes through `lang('48,000')`, `lang('4.9')`, `lang('87%')`, `lang('24/7')`, so Turkish shows `48.000` and French `4,9`; `tests/design_template_figures_translated_test.php` refuses one written bare in a `'value'`.

## What does a page say without the shop?

- The Events template's Tickets page asks `pg_design_template_shop_on()` for its intro, its search description and the question about registering after buying; without the shop it speaks of registering and an invoice. Its invoice note then follows the page header directly, so it takes its own space above.
- Reviews on a product page name neither a membership nor any one kind: the gym's gift cards open the same page.
