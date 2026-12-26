---
name: product-attribute-kinds
description: Plan (owner 2026-12-25): product attributes get a kind (colour, swatch, buttons), a use (choice, quality, a way to look at the product) and a meaning; pictures get an order and an alt text
priority: 6
---

## What is it for?
- A shopper picks by sight. Today every option is a word in a list: a shoe shop cannot show its colours as dots, a furniture shop its fabrics as swatches, and a list filtered by "Red" still shows each article's first picture.
- A shop also wants to show the same article another way without it being another article: a lamp lit and unlit, a dress on a model and laid flat. The owner showed a lighting shop whose list has a switch "Light" that swaps every card's picture.
- What an option means (a colour, a size, a material) is known to nobody outside the shop today: the feeds and the search engines' product data send none of it.
- A product's pictures have no order of their own and no text for somebody who cannot see them.

## What did the owner say?
- Owner (2026-12-25, in the architect's window, with the recording): "ürünler için zaten attribute ve varyantlar için özellikler düşünüyordum ... attr. ler için değişik özellikler yazı dışında seçilebilir renk, frontend de de görünür, diyelim ayakkabı sitesi bu şekilde kırmızı seçince sadece kırmızı varyantları gelir gibi. planı geniş kapsamlı düşün".
- Owner (2026-12-25, on the first drawing, which had a section "Views" of its own): "ürün özellikleri bölümünü güçlendirme yoluyla yapabilirsek daha iyi olur". On the second drawing: "bu şekilde iyi planlanmış şekilde planı dağıtalım koordinatörlere".
- So nothing gets a section of its own: every part is the Product Attributes screens, Edit Product and the shop's pages made stronger. No new table.

## Which parts does it have?
- **Kind**: how an attribute's options are drawn. Text (today), colour, swatch picture, buttons, number with a unit, yes or no.
- **Use** ("What for"): a shopper's choice (today), a quality of the product (today's mark "A product can have several of these" lives under it), or a way to look at the product. The last is the recording's switch: its options are bound to a product's pictures.
- **Meaning**: colour, size, material, pattern, gender, age group or none; what leaves the shop reads it.
- **Pictures**: an order the shop sets and an alt text.

## Where is the rest?
- What every step keeps, and the columns: `product-attribute-kinds-rules.md`.
- What the shop's pages do: `product-attribute-kinds-shop.md`.
- How each panel screen is put together: `product-attribute-kinds-screens.md`.
- The steps and which wait for which: `product-attribute-kinds-steps.md`.
- Owner (2026-12-25, agent channel poll 519, message 8165): "Evet, hepsi". The fifteen columns and the key of the rules file are approved, the pictures' too.

## What is not in it?
- A product page's price, stock or product by an attribute that is no shopper's choice: those belong to variants, as today.
- A variant table. A variant stays a product of its own in a variant set (`commerce/variant-set-overview.md`).
- Video and a turning picture among a product's pictures, and a 3D picture of a product: the owner asks for them by themselves; the pictures' rows are shaped so that a kind can join them.
- The designer's block "Variant Picker": it stays a drawn piece for marketing pages, bound to no product.

Related: docs/memory/commerce/variant-set-overview.md, docs/memory/commerce/product-attribute-several.md, docs/memory/commerce/products-variant-model.md
