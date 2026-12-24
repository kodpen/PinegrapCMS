---
name: product-bundle-part-switched
description: A product a bundle holds cannot be switched to a gift card, a recurring payment or a donation: which screens, lists and files refuse it and with which sentence
module: bundle_parts, bundles
---

## Can a product inside a bundle become a gift card, a recurring payment or a donation? (#20155)
- No. The save is refused before anything is written, with the sentence the Bundle card gives when such a product is added (`pg_bundle_component_problem()`) and the names of the bundles that hold it.
- Before, Edit Product saved it: the bundle went on selling, and its buyer got no gift card e-mail and no recurring payment, as completion reads the bundle's own row.

Related: [[product-bundles]], [[product-bundle-parts-told]].
