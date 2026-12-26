---
name: attribute-option-meaning-value
description: Which of Google's gender and age group values an attribute's option is: the column meaning_value, its "Not sent", the label's fallback, who writes and reads it
module: product_attribute_meanings
---

## How does an option called "Kadın" go out as female?
- An option of an attribute whose meaning is gender or age group holds Google's value for it in `product_attribute_options.meaning_value`. An empty column falls back to the label, where the label is Google's own word.

Related: docs/memory/commerce/product-attribute-meaning-goes-out.md
