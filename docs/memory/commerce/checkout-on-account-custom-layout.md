---
name: checkout-on-account-custom-layout
description: "Put it on my account" on checkout pages with a custom layout: the $on_account variable, when it counts, what an older layout file has to add (#18746, PR #18779)
module: checkout_on_account
---

## When does a custom layout offer "Put it on my account"?
- When `pg_erp_open_account_option()` gives the choice, the order has no recurring line (`submit_order.php` refuses it there) and the layout that draws the page prints it: `pg_checkout_on_account_for_layout()` (`includes/fn/checkout_on_account.php`).
- The generated layouts (`includes/templates/express_order.php`, `order_preview.php`) and the starter site's own files (101, 256, 476, 497, 1077) print it.
- It then counts in `number_of_payment_methods`, last in the list. A card that is the only other method stays chosen beforehand, as with the system layout; a customer sent back after choosing the account finds the account chosen.
- Symptom fixed: a shop with the starter site's checkout turned the setting on and its customers were offered the card only.

## May the account be the only way to pay?
- Yes, in the system layout and in a custom one that prints it: it opens the payment section by itself, with the card, PayPal, offline payment and gift cards off (#18785). An older layout file still says there is no payment method.
- The order preview widget follows the same rule (`pg_op_offer_on_account()`, #18865); before, it offered the account only beside another method and such a shop's buyer could not finish the order.
- Neither layout, nor the Express Order widget (#18870), offers it with a recurring line; the submit refuses it.

## What about a site's own older layout file?
- An update never changes it. A file that does not name `$on_account` works as before: the choice is not counted, so a single card stays the one method with its heading and no radio.
- To offer it, the owner adds this after the `$offline_payment` block, inside `if ($payment)`, in Edit Layout of the express order page and of the order preview page:

```php
<?php if ($on_account): ?>
    <?php if ($number_of_payment_methods == 1): ?>
        <h3><?=h($on_account['label'])?></h3>
    <?php else: ?>
        <div class="radio">
            <label>
                <input type="radio" name="payment_method" value="<?=h($on_account['value'])?>">
                <?=h($on_account['label'])?>
            </label>
        </div>
    <?php endif ?>
    <p><small><?=h($on_account['note'])?></small></p>
<?php endif ?>
```

## Why does the order preview widget not get it from there?
- It reads the same branch with `layout_data_only` and adds the choice itself (`pg_op_offer_on_account()`), so that branch leaves it out for the widget; counted twice, one card would read as three methods. With no other method the widget opens the payment section the branch left closed.

Tests: `tests/checkout_on_account_layout_test.php`.

Related: docs/memory/designer/order-preview-widget.md, docs/memory/erp/erp-credit-limit-and-on-account.md, docs/memory/commerce/payment-method-lists.md
