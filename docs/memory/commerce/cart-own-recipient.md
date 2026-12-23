---
name: cart-own-recipient
description: The shopper's own cart recipient ("myself", kendime): stored under the page language's word, found again under the word of every language file, so a changed site language opens no second recipient
module: cart_own_recipient
---

## How is the shopper's own recipient stored?
- As a name like any other: `ship_tos.ship_to_name` = `lang('myself')` in the language of the page that opened it ("kendime", "mich selbst", "moi-même"). Nothing else marks it.

## How is it found again?
- `pg_own_recipient_is($name)` (`includes/fn/cart_own_recipient.php`): the whole name, in any case, is the wording of the key `myself` in one of the offered languages, or the English key.
- `pg_ship_to_name_for_add()` turns each of those words into the page's own; `pg_ship_to_find_id()` then takes the recipient under that word, else the first one under another language's (`pg_own_recipient_pick()`). The stored name is not rewritten: the cart keeps showing "kendime".
- An offer's gift with one recipient, the claim button of a pending offer, the "same as billing" box of the shipping address page and widget and `myself_upsell.php` ask the same functions, and so does "same as shipping" on the express order page with several recipients.
- MailChimp's SELF_GIFT field (S, G, B) reads the order's recipient names through `pg_own_recipient_mix()`; before #18729 it knew the English word only, so every own order of a Turkish shop counted as a present.

## Why only the key "myself"?
- The Turkish wording of "Me" is "Ben", a person's name; "Me", "Moi", "Ich" typed by a shopper stay people. A new comparison uses `pg_own_recipient_is()`, never a word list of its own.

## What was the symptom? (#18275)
- A cart opened in Turkish, then the site's language changed, or the same shop visited under another language's address: the next product opened a second recipient. The checkout asked for the address twice and charged two parcels.

## And in the address book? (#18935)
- `pg_account_saved_address()` (`includes/fn/cart_sign_in.php`) finds the customer's own entry under the page's word, else the newest one under another language's. The shipping forms start with it, the classic shipping step updates it and the order's completion adds no second one. The entry keeps its stored name.
- The recipient lists (`initialize_recipients()`, `add_recipient()` in `includes/fn/mail.php`) leave every such word out. Before, a site changed from Turkish to English offered "kendime" beside "myself" as another person and the address form was empty.

## What still compares with one language's word?
- The PayPal Express address in `submit_order.php`; the address book write of `express_order.php` (#18947), which adds a second own entry.

Tests: `tests/cart_recipient_kept_right_test.php`, `tests/saved_address_own_word_test.php`. Related: docs/memory/commerce/cart-product-changes-hunt.md, docs/memory/commerce/offer-gift-lines.md
