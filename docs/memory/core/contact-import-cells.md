---
name: contact-import-cells
description: Contact importer (import_contacts.php): cells read by pg_import_contact_value() (yes/no, dates, lengths, export guard undone), repeated headings left out, Turkish headings, the screen's hint
module: ecommerce, contact_import
---

## How is a cell read?
- `pg_import_contact_value($column, $cell, $max_length, $heading)` (`includes/fn/ecommerce.php`) answers `array('value', 'problem')`; the screen adds each problem to its line list (`pg_csv_problem_list()`). `pg_import_contact_cell()` is the same without the problem (the user importer uses it).
- Every cell is trimmed and loses the apostrophe the export's `csv_cell()` put before `= + - @` (`pg_csv_formula_unguard()`), so an export imports back unchanged (#5335).
- `opt_in`: `pg_opt_in_answer()`, empty or unknown says nothing (`contact-import-opt-in.md`).
- `affiliate_approved`: `pg_import_yes_no()` reads 1/0, y/n, true/false, on/off, e/h, yes and no in every shipped language (`pg_yes_no_words()`) and Excel's TRUE/FALSE in them (WAHR, FAUX, …), any case, accents or not; the contact, user and product imports share it, and a test keeps a word from meaning yes in one language and no in another. Empty or unknown is 0, an unknown one with a problem: consent is never guessed. Before, "Evet" became 0 without a word (#5331).
- `expiration_date`: `pg_import_cell_date()` (site order with `/ - , .`, ISO with `-` or `/`, a time after it dropped); empty or zeros only (`pg_date_input_zero()`, `import-zero-dates.md`) is no end. An unreadable date is left empty with a problem, but a row that also has a member ID is not imported (`pg_contact_import_member_end_problem()`), as the contact form refuses it. Dates already stored are not repaired.
- Text longer than its column is cut with a problem. The lengths come from `SHOW COLUMNS FROM contacts` (`pg_import_column_lengths()`), not a list in the code, so a migration that widens a column needs nothing here.
- `affiliate_commission_rate`: `pg_contact_import_value()` (`includes/fn/contact_import.php`) keeps 0 to 100, as the contact form; anything else is left empty with a problem.
- `email_address`: `pg_contact_import_email()` once, before the unique mode and the opt-out look-up, so both compare the address that is stored.
- `affiliate_code`: `pg_import_affiliate_code()` leaves a code another contact already holds empty, with a problem (rows written earlier in the same file count). Checkout and the commission screens find the affiliate by the code, and the contact form refuses a taken code; before, re-importing an export doubled every code. The user importer (`import_users.php`) clears it the same way, without a problem line.

## What happens to two headings for one field?
- `pg_import_unique_columns()` keeps the first heading per contacts column and leaves the later one out; the result names them ("These columns fill the same field…"). Outlook writes Title + Job Title and Location + Office Location: the insert named the column twice and MySQL stopped the whole import with "Query failed." (#5330).

## Which headings are known?
- `convert_column_name()` folds the heading with `pg_list_search_fold()` (İ, I, ı are i; lower case), drops spaces, `_` and `-`, then looks in a Turkish map (Ad, Soyad, E-posta, Şirket, Unvan, Cep Telefonu, İş Telefonu, Adres, Şehir/İlçe = city, İl = state, Posta Kodu, Ülke, Açıklama/Not, İleti İzni, Üye Kimliği, Bitiş Tarihi, …) and then the English names (#5332).
- What neither list knows goes to `pg_contact_import_heading()` (`includes/fn/contact_import.php`): a lead scanner's English (Given name, Surname, Telephone, Postcode, Town) and German, French and Spanish, without case, accents or signs. Import Users asks it too. "Name" beside "Vorname" is the surname (`pg_contact_import_columns()`). Before, a German scanner's file made contacts with no name.
- The file box takes `accept=".csv,.txt,text/csv"` and a hint says the first row names the columns, an export imports as it is, and which headings are known.

Related: docs/memory/core/export-import-columns.md
