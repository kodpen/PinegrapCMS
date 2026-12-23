---
name: component-variant-typed-name
description: A component variant found by a typed name (AI assistant, place_component): pg_co_variant() takes any case, Turkish İ, I, i, ı as one letter; drawing a place does not fold
module: component_overrides
---

## How is a variant found by a name somebody typed? (#18307)
- `pg_co_variant($tree, $name)` tries in this order: the exact name, a former name, the name in any case (`component-overrides-variant-places.md`), then the name with İ, I, i and ı as one letter (`pg_list_search_fold()`). So "ince" finds "İnce" and "ışıklı" finds "IŞIKLI".
- Symptom before: the designer's AI assistant was told that there is no such variant, because `mb_strtolower()` makes "İ" an i with a combining dot and "I" an "i".

## What if two variants match only by the folded letters?
- Neither is chosen: the answer is null. The assistant is then told "variant: one of …" with every name, so it asks again with the exact one.

## Why do pg_co_variants() and pg_co_variant_key() not fold?
- They say which names are taken, and the second of two equal names is dropped. Folded there, a stored variant "Kısa" beside "kisa" would be lost.

## Why does drawing a place not fold?
- A place keeps the variant's own name, so it needs no fold. `pg_co_apply_variant()` passes `$fold = false`: the place of a deleted variant goes on showing the default instead of a similarly named variant, and the site draws what the canvas draws.
- The twin `CO.variant()` (`assets/js/pg_component_overrides.js`) has no fold for the same reason: the designer only passes it names from the list or from a place.

## Tests?
- `test_component_overrides_variant_found_with_turkish_letters` in `tests/component_overrides_variants_test.php`.
