---
name: design-template-sample-figures-words
description: Booking prices per base currency in every design template, words that need the shop, and shared lang keys that read wrong in Turkish
---

# Sample figures and small words of the design templates

## How is the price of a sample booking service written?

- As an array per currency (USD, EUR, GBP, TRY), read by the template's `$booking_price(...)` closure: minor units of the site's base currency, the dollar's figure for a currency without its own. A bare number (`'price' => 4000`) shows $40 on one site and ₺40 on another; the dealership's 450000 showed as $4,500.
- A service the template lists with a price takes that array, never a second figure: brewery `$tours`, coworking `$spaces` and `$plans`, pharmacy `$checks` and `$services`, photo `$package_prices`, veterinary `$services`, bikeshop `$fit_prices`.
- Only the salon keeps its older `$online_price('<key>')`; Ski Resort builds its services from its lesson prices.
- `tests/design_template_booking_prices_test.php` refuses a bare number in every template.

## Why can the clinic's list and its booking still differ?

- The clinic writes its price list as translated text (`lang('$80')`, `₺2.500` in Turkish), so the list follows the site's language and the booking its base currency: a Turkish site with a dollar base shows ₺2.500 in the list and $80 in the booking. The two agree where language and currency go together.
- The law firm and the realestate cards write text prices in the same way.

## Which services does each of these offer?

- Coworking: The Boardroom and The Huddle Room by the hour, the Day desk at the day pass's price. "Meeting room" at $25 matched no room card.
- Clinic: Family Medicine, Paediatrics and Cardiology with the length and price of the services page.

## Which words are shared and read wrong?

- `lang('Received')` is "Alınan" (goods), `lang('Sold')` "Satılan" (a count), `lang('Update')` "Güncelle" (a button), `lang('Services')` "Servisler". A status or label takes its own key: `Application received`, `Request received`, `Work sold`, `Campaign update`, `Our Services`.
- A figure in text goes through `lang('48,000')`, so Turkish shows `48.000`.

## What does a page say without the shop?

- The Events template's Tickets page asks `pg_design_template_shop_on()` for its intro, its search description and the question about registering after buying; without the shop it speaks of registering and an invoice. Its invoice note then follows the page header directly, so it takes its own space above.
- Reviews on a product page name neither a membership nor any one kind: the gym's gift cards open the same page.
