---
name: designer-class-dedupe
description: How the designer replaces a class of the same family when one is added (deduplicateCssClass, _sdClassFamily): breakpoint, bg- colours only, conflict mark, test
---

## What happens when a class is added?
- `deduplicateCssClass(cssClass, newClass)` in `style_designer.src.js` drops the classes of the new class's family before it is added. The family comes from `_sdClassFamily(cls)`: the LONGEST entry of `CLASS_MUTEX_PREFIXES` the class starts with (`p-sm-3` → `p-sm-`, `d-md-block` → `d-`) plus the breakpoint infix (`sm|md|lg|xl|xxl-`) right after it.
- Only classes of the same family at the same breakpoint go: `d-md-block` beside `d-none` keeps it and replaces `d-md-flex`; `d-flex` replaces `d-none` and keeps `d-md-block`; `p-4` replaces `p-3` and keeps `p-md-5`.
- Before #1728 it removed every class of the short prefix, so typing `d-md-block` on a `d-none` element dropped `d-none`.

## Which bg- classes replace each other?
- Only the background colours Bootstrap ships: `bg-primary` … `bg-dark`, their `-subtle` forms, `bg-body`, `bg-body-secondary`, `bg-body-tertiary`, `bg-white`, `bg-black`, `bg-transparent`. `bg-danger` replaces `bg-primary`.
- `bg-gradient` and any other `bg-` class (a site's own `bg-a`, `bg-hero`) belong to no family: they never remove, and are never removed by, another class. `bg-primary bg-gradient` and `bg-body bg-gradient bg-a` can be built from the class box. `bg-opacity-` is its own family.
- Before PR #14729 (issue #14722) every `bg-` class removed every other one, so `bg-gradient` could not stay beside a colour.

## Who uses the rule?
- The Attributes class input (`addClassToken()`) and the Options panel's `button[data-util]` pickers call `deduplicateCssClass()`. `select[data-util]` removes only its own exact prefix (already per breakpoint).
- The conflict mark on a user chip in the Attributes panel (`hasConflict`) is `_sdClassSameFamily(cls, builtin)`: the same family and breakpoint as a built-in class, so a `bg-gradient` chip beside a built-in `bg-primary` is not marked (PR #14729).

## What is left as is?
- `flex-` is one family, so `flex-column` still replaces `flex-wrap`; `text-` is not a family on purpose (alignment and colour coexist). A class that happens to start with a prefix (`my-class` → `my-`) is in that family. The predictor's `slot()` ([[style-predictor]]) knows the real property sets if a later step wants them.

## How is it tested?
- `tests/designer_class_dedupe_test.php` cuts the prefix list, `_sdClassFamily()`, `_sdClassSameFamily()` and `deduplicateCssClass()` out of the script and runs them under Node.
