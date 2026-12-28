---
name: design-front-page
description: Which page stands for a design on its Page Design Studio card and when the editor opens without a page: home page, else a public standard page, else one that shows itself; styles counted as moved
module: design_front_page
---

## Which page does a card show and the editor open?
- `pg_design_front_page_key()` (`includes/fn/design_front_page.php`), asked by the card (`pg_designer_home_design_card()`) and by `edit_system_style.php` without `&page=`, among the pages the operator may open: the site's home page when the design draws it; else the first standard page (by id), not a draft, in a public folder; else the first other type that shows itself; else the first page.
- Types that need a record, a cart, a step before them or a sign-in do not count (`pg_design_dependent_page_types()`).
- The folders are read once a request, and not at all while every design listed has a home page.
- Symptom it fixed (#20956): a moved set of 148 pages took its lowest id, a confirmation page `design_preview.php` cannot draw: an empty card, and the editor opened on it.
- Left: with no home page the first public standard page can be a small one (the starting site's order terms). Setting the home page settles it.

## When does the move screen count a style as moved?
- `pg_ltd_moved_styles()`: it has no page left, and a page of a Legacy design came from it, or a run moved it with a set whose design still has pages. It is kept so that Back to classic can bring its pages back; the row says "Already moved" and cannot be chosen, nor can a set moved whole. After Back to classic it counts as classic again.

Tests: `tests/design_front_page_test.php`.

Related: docs/memory/designer/designer-home-pictures.md, docs/memory/designer/legacy-to-classic.md
