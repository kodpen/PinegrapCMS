---
name: designer-new-rule-at-rule-start
description: Where the Options panel's pure writers put a new rule before the class's @media rules: the outermost at-rule's real start, found by a scan that skips strings and comments (#12463)
---

## Where does a new state or Normal rule go?
- `PGOptionStates` (`pg_option_states.js`, `addRule()`): before the class's first rule inside an at-rule, at the start of the outermost at-rule holding it (`atRuleStart()`); without one, at the end. Used by the State rows (`write()`), Transform, Effects, Text "More" and Pointer (`tfPut()`).
- `PGSizeStyle` (`pg_size_style.js`, `mediaRange()`) finds a size's `@media` the same way, for the size order and for taking an emptied block out.

## Why a scan and not the last `@`?
- Fixed in #12463: the nearest `@` before the rule was taken for the at-rule's start. An `@` in a `url(hero@2x.jpg)`, a string or a comment of an earlier rule in the same `@media` made a new Hover rule land inside that declaration, breaking the User Styles; in PGSizeStyle the Medium block was missed and a new Large value went before it, so Medium's won at every Large width.
- The scan counts only an `@` at the top level outside strings and comments, so an `@media` inside `@supports` gives the `@supports`: a state rule inside it was not read back (`ruleOf()` takes rules outside at-rules) and was added again on each change.

## Where else is the same look?
- `pg_custom_style.js` `insertAt()` (the "This element" base rule) still takes the last `@`: issue #12464.

## Where is it tested?
- `tests/designer_option_states_test.php` (`test_designer_option_states_new_rule_place`), `tests/designer_size_style_test.php` (`test_designer_size_style_at_in_a_url`).

Related: docs/memory/designer/designer-options-states.md, docs/memory/designer/designer-size-per-screen.md, docs/memory/designer/custom-style.md
