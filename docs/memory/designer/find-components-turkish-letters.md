---
name: find-components-turkish-letters
description: The designer Assistant's find_components and place_component fields find names with İ, I and ı: both sides go through pg_list_search_fold(); an exactly written field label comes first
module: designer_ai_place
---

## How does the Assistant's component search compare names?
- `pg_design_ai_find_components_in()` folds the words and the names (palette blocks, shared components, My library entries and their group) with `pg_list_search_fold()`: İ, I, ı and i are one letter, the rest lower case.
- So "iletişim" finds "İletişim Kartı" and "çalışma saatleri" finds "ÇALIŞMA SAATLERİ". Before, `mb_strtolower()` made İ an i with a combining dot and I an i, and the Assistant answered that there is no such component (#18264).

## And the open fields place_component fills?
- `pg_design_ai_place_fields()` takes a field by its id or its label as written; only when none is written the same, by the folded label. Two labels may differ in ı and i alone ("Acı", "Aci").
- A variant's name is compared elsewhere (`pg_co_variant_key()`, `includes/fn/component_overrides.php`), still with `mb_strtolower()`.

Tests: `tests/designer_ai_replace_place_test.php`. Related: docs/memory/designer/studio-assistant-replace-place.md
