---
name: designer-open-items-hunt
description: Bug hunt of the designer-open-items plan (Balance lines, Check for issues, component options, Assistant bind_list and move_to_variables): fixes, what read clean
---

## What was fixed? (#15895)
- Check for issues › Inline styles › "Move into a class" wrote into a custom style class other elements share (a copy keeps it): they took the moved style too, and "Move all" gave every copy the last one's values. The class is now split first (`PgDesignIssues.moveInto()`, `designer-check-for-issues-own.md`).

## What became an issue?
- #15897: the moved rule `.pgs-x { … }` loses to a stronger Bootstrap rule (`.btn:hover`, `.navbar-nav .nav-link.active`) where the inline style won; keeping the look needs a decision.

## What read clean?
- Balance lines: `PGSizeStyle.balanceOn()` / `balanceWrite()` per size, the switch's write through `_sdStateWrite()`, the lazy load of the part `spacing`.
- Check for issues: `classFindings()`, `definedClasses()`, `inlineFindings()`, the page order of `_isFix()` and its undo steps, the window's gating (full access, not the component editor).
- Component options: the PHP and JS twins (`pg_co_options()`, `pg_co_apply_options()`, `choicesKept()`), the place's rows and `placeChoose()`, the site's first-value drawing (`_expand_shared_refs()`), Detach, the option form's writes through `_sdCoWrite()`.
- The Assistant: `_swBindList()` / `_swBoundListTree()` (new ids, bindings kept), `_sdVarsMoveAll()` and `_sdVarsMoveStyle()` against `pg_design_ai_repeated_values()`, the card's `skip` order.

## What was left?
- Not opened on a sandbox: DSO1 and DSO2 (states for several elements, background under a state) were not read.
