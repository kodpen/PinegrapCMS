---
name: classic-detail-sold-out-word
description: What the classic catalog detail page (get_catalog_detail.php) says about a sold-out product without an Out of Stock Message: "Out of stock" (#19342)
---

## What does the classic product page say when a sold-out product has no message?
- "Out of stock", in the place of the product's own Out of Stock Message. The message wins when there is one; a product that may be back ordered gets no word, because it can still be bought.
- In a product group's drop-down such a product's line ends with " - Out of stock".
- Symptom before: the page only left out the cart button and gave no reason.
- Test: `test_classic_catalog_sold_out_product_says_so_without_a_message` in `tests/classic_catalog_test.php`.
