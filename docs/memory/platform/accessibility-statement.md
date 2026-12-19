---
name: accessibility-statement
description: Accessibility statement (system widget accessibility_statement, view_accessibility.php?statement=1): settings card, conformance verdict from the nightly report, known limitations, W3C structure
module: widgets_accessibility
---

## What is it?
- The statement the EU Accessibility Act and EN 301 549 ask for, in the W3C statement structure: commitment and scope, conformance status (WCAG 2.2 AA, EN 301 549), known limitations, feedback and contact, assessment approach, enforcement procedure, date. Code: `includes/fn/widgets_accessibility.php`.
- Two ways out: the system widget kind `accessibility_statement` ("Accessibility Statement", `bi-universal-access`; JS starter only, no Messages block, no edit chip) and a printable page `view_accessibility.php?statement=1` (managers and up) for a site without such a page. The report's toolbar has "Create the statement page" (opens the settings card, whose text says to place the widget) and "Print the statement".
- The older palette block `legal-accessibility-statement` (Blocks › Legal) stays: fixed text the operator writes, nothing from the report.

## Where are the texts kept?
- Site Settings › Visitors and privacy › Accessibility Statement (`pgset-a11y-statement`, `settings/privacy.php`, saved in `privacy.save.php` when the hidden `a11y_statement_card` is posted): organisation, scope, contact, feedback, enforcement, date. One `config_text` row `a11y_statement` as JSON, no schema; all empty deletes the row. `pg_a11y_statement_clean()` trims, cuts each field at `pg_a11y_statement_fields()` (characters), drops a date that is not a real Y-m-d.
- Empty organisation or scope: the site name (`HOSTNAME_SETTING`); empty date: today; empty contact, feedback or enforcement: that part is left out.
- Dates a visitor reads (statement date, last check) go through `pg_a11y_statement_date_text()`: month name in the page language, day and month in the site's order ("2 November 2026", "November 2, 2026"), never Y-m-d.

## How is the conformance decided?
- `pg_a11y_conformance()` (pure) over the report's stored findings (`pg_a11y_report_summary()`, codes the rule registry still names): `unchecked` until a full pass has finished (no claim, #2041), `full` with no finding, `none` when error findings stand on at least half the pages checked (`pg_a11y_pages()`), else `partial`; "Assessment approach" says the check covers only part of each criterion.
- Pages: the ones the last full pass checked (`pg_a11y_pass_record()`), also for the half-the-pages verdict. "Assessment approach" (`pg_a11y_assessment_text()`) says "M of N" when some could not be rendered and "every night" only while `seo_a11y_job` is switched on (#5853).
- Known limitations: `pg_a11y_statement_limits()` one row per check with findings, errors first, then by page count; label, criterion with name, level, pages.

## Tokens and flags?
- Static: `__a11y_organisation`, `__a11y_scope`, `__a11y_standard`, `__a11y_conformance` (the claim), `__a11y_contact`, `__a11y_feedback`, `__a11y_enforcement`, `__a11y_assessment`, `__a11y_date`, `__a11y_last_check`, `__a11y_pages`, `__limit_total`. Row (loop_area): `__limit_label`, `__limit_criterion`, `__limit_level`, `__limit_pages_text`, `__limit_pages` (`accessibility-statement-page-count.md`).
- All escaped once; scope, contact, feedback, enforcement keep line breaks as `<br>`.
- Flags (`pg_a11y_statement_flags()`): `a11y_assessed`, `a11y_unchecked`, `has_limitations`, `no_limitations`, `has_contact`, `has_feedback`, `has_enforcement`, `has_last_check`.
- `no_limitations` needs a finished pass; before it the starter shows the print view's "listed once the first full check has finished" under `a11y_unchecked`. The starter has every print-view section in its order (`accessibility-statement-hunt.md`).
- JS palette `SW_ACCESSIBILITY_STATEMENT_TOKEN_GROUPS`: `check_bindings.php` reads only `SW_[A-Z_]*TOKEN…`, so a digit (`A11Y`) would hide it.

## What is not verified?
- `tests/a11y_statement_test.php` covers the pure parts; the widget on a live page and the card's save need a dev site.
