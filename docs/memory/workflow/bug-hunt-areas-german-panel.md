---
name: bug-hunt-areas-german-panel
description: Bug hunt of the German panel (2026-12-01, PR #12766): what it fixed, issues #12772 (date pattern) and #12773 (sheet decimal comma), what read clean
---

## What was the area?
- The panel in German (`lang-pack-german.md`): text left in English or Turkish on the busiest screens, placeholders and plurals in German wordings, dates and numbers, long German words at 1440 and 390 px, light and dark.
- Read: every `'tr'` comparison in PHP and the panel's scripts, the date helpers (`get_absolute_time()`, `get_relative_time()`, `pg_list_period_*`), `pg_number_separators()`, the PHPMailer set-up in `email()`. Opened on a `setup_sandbox.sh` site with `config.software_language` set to `de`: dashboard, All My Pages, View Orders, an order, Products, Roles and Permissions, Contacts.

## What did it fix?
- `pg_list_period_week_first_day()` (`fn/list_period.php`) returned Monday only for `tr`: list weeks, the bookings agenda, booking and queue week days and the Workspace calendar started on Sunday in German. It now reads the language's `first_day` (`pg_software_language_first_day()`).
- PHPMailer's own error texts were set to Turkish only; `pg_mail_phpmailer_language()` (`fn/mail.php`) now takes the panel language whenever PHPMailer ships a file for it (`de` included). Nothing in the code matches PHPMailer's English text.
- View Orders at 390 px: the longer "Sortieren nach" left the status select a 24 px empty box (the phone row did not wrap). The row wraps and the status filter starts at 5 rem; English stays one row.
- Lists drawn as cards on a phone: the label was absolutely placed, so a two-line label ("Kampagnen-Manager" on Roles and Permissions) ran over the next row. The cell is a flow-root and the label floats in its padding; Offers' buttons label keeps its old place.
- German short months mixed forms ("31 Okt – 1 Dez. 2026"): now Jan., Feb., März, Apr., Mai, Juni, Juli, Aug., Sept., Okt., Nov., Dez. (`tests/lang_pack_german_months_test.php`).
- 31 dashboard and order shipping keys added after the last top-up were English on the dashboard ("Products with stock", "No other user has signed in yet."); topped up.

## What became an issue?
- #12772: dates are built from the site's date order only, so German reads "Dienstag, 1 Dezember, 2026", "Mo 17 Mai 2021" and, through `prepare_form_data_for_output()`, "1/1/2016" (Offers' Start Date); a per-language pattern is a choice for the shared date helpers.
- #12773: `ws_calc_decimal_comma()` (`workspace/calc.php`) was Turkish only, so a German sheet read `1,5` the English way; it follows `pg_number_separators()` now (`workspace/workspace-calc-numbers.md`).

## What read clean?
- `lang_pack.php de --check` 0 problems; no German wording keeps `{suffix:N}`, none holds Turkish text; figures and money use 1.234,56 from the `1,234.56` key.
- No page wider than the window on the screens opened; dashboard, orders, order, products and pages at 1440 px broke no button or table head.
- Kept as decided (`core/software-languages.md`): `erp_percent_text()`, the taxonomy locale, the fallbacks in `pg_fields.js` and the designer's booking calendar, `pg_legal_documents_on_for_new_site()`.
- "Envanter Konumu" on the Products card is the Turkish starter data's stored label, not panel text.

## What was not reached?
- About 800 other keys added since the German top-up stay English until the next top-up (`lang_pack.php de --missing`); only the dashboard's and the order shipping texts were added.
- The Workspace (off on the sandbox), the designer and the three owner-held areas (editor toolbar, the phone panel as a whole, the Site Settings layout).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/lang-pack-german.md, docs/memory/core/software-languages.md
