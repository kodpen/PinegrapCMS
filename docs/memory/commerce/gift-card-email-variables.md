---
name: gift-card-email-variables
description: The product screen's Email Gift Card variable buttons (^^code^^, ^^amount^^ …): where the list lives, how it stays in step with the sender (#4449), what ^^amount^^ prints, the starter dumps' texts
---

# Gift card e-mail variables on the product screen

## What does the screen show?

Under the gift card e-mail's Subject box and under the plain-text Body
(the "Insert a variable" heading) one button per variable:
`^^code^^`, `^^amount^^`, `^^from_name^^`, `^^recipient_email_address^^`,
`^^message^^`, `^^delivery_date^^`. A click inserts the token at the caret
of the box above (`product_builder.js`, `.pg-pb-giftvar` handler).

## Where does the list live?

`pg_pb_gift_card_variable_names()` and `pg_pb_gift_card_variable_buttons()`
in `product_builder.php`. The names are the `$fields` the gift card e-mail
replaces in `includes/fn/order_completion.php`; a new field there must be
added to the list too. `tests/gift_card_email_variables_test.php` checks
each listed name against the sender's source.

## What did it fix?

Before #4449 `$output_gift_card_variables` was set to `''`, so the heading
stood over nothing and an operator could send a gift card e-mail without
the card code.

## What is sent when the plain-text Body is empty?

The built-in text: "Gift Card", the code, the amount, who it is from and the
message (`pg_order_gift_card_email_line()`), as for a deleted e-mail page. The
product screen chooses plain text and asks for no Body; the mail queue refuses
a message without content, so before #23344 a paid card's code never reached its
recipient ("The message has no content."). A Body that has text but no
`^^code^^` is sent as the shop wrote it. A card whose mail was refused before is
not mailed again by itself: its code is on the gift card's own screen.

## Does `^^amount^^` print a currency sign?

No. It is the card's value as a bare figure with the site's separators,
trailing decimal zeros cut (`25`, `12,50`). A subject or body writes the
sign itself: the English starter dump has `$^^amount^^`, the Turkish one
`₺^^amount^^`, like its gift card e-mail page (pregion 2225).

## What do the Turkish starter products mail?

The four e-gift card products (GC10 to GC100) of `turkish_default` send the
subject `₺^^amount^^ Hediye Kartı – [[^^from_name^^||Bir dostunuzdan]]`
and the plain-text body's `Kimden: [[^^from_name^^||Bir dostunuzdan]]`.
Before #4462 (PR #4662) they sent a half-English subject (`$^^amount^^ Hediye Kartı
[[^^from_name^^|| an Anonymous Giver]] a`). Only the dump changed; running
sites keep their texts (`workflow/decisions-made-data.md`).
`tests/starter_gift_card_texts_test.php` pins the texts.
