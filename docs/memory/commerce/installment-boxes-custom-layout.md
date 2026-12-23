---
name: installment-boxes-custom-layout
description: The instalment boxes (.installment_box, Iyzipay) of old custom checkout layouts: script in frontend.src.js, works where the browser refuses storage (#18039), how to try it on a sandbox
---

## Which pages have these boxes?
- Express order and order preview pages on an edited custom layout of the Turkish starter site (`tests/fixtures/turkish_default/layouts/476.php`, `101.php`, `1077.php`). The English layouts have none; the visual designer's widgets use `_eo_render_installment_box()`, whose script keeps nothing in the browser.
- The script is the first `ready` block of `frontend.src.js` and its hand-patched twin `frontend.min.js`. It runs when the page prints `payment_gateway_installment_option` (gateway Iyzipay, instalments 2 or more).

## What happens where storage is refused?
- A click selects the box's radio first and only then keeps it in `localStorage`; the read and the write each have their own `try`. Symptom before: one uncaught error a click, though the choice was selected and posted.
- The kept value (`radio_installment_` + the radio's id, empty in these layouts) is read only on a click and never on page load. After a refused payment the server's form puts the choice back.

## How is it tried?
- `tests/installment_choice_storage_test.php` runs both twins under Node with storage working, blocked, full and holding a broken value.
- On a sandbox: copy layout 476 over `pinegrap/data/layouts/256.php` (express-order), set the Iyzipay columns of `config`, give the page a quick add product group. iyzico cannot be reached, so `$installment` stays false (set the layout's condition by hand) and `get_installment_options` is answered in the browser. Type the card number slowly: the formatter scrambles fast typing.
- Paying ends at "the chosen number of instalments is not offered for this card", since the server asks iyzico itself.

Related: docs/memory/commerce/order-preview-step-links-and-installments.md, docs/memory/ui/site-button-box-without-storage.md
