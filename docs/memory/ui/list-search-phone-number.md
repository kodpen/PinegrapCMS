---
name: list-search-phone-number
description: A phone number typed with spaces in a list's search box is one word where the list searches a phone column (Contacts, ERP > Accounts): which pieces are joined, and the one function that cuts the box
module: list_table, list_paging, sms
---

## Which lists read a typed number as one word?
- Those with a `pg_phone_search_column()` among their search columns (Contacts, ERP > Accounts, Submitted Forms since #23097, there as the `expr` of an `in` column). In every other list the box is cut at its spaces as before.
- `+90 532 000 00 01` finds the number stored as `0532 000 00 01`, `+90 (532) 000-00-01` or `00905320000001`; until #18597 only the one stored with the same groups (issue #18539).
- Any country's number is looked for by its national part (`pg_phone_search_national()`, `includes/fn/sms.php`): `+1 555 123 4567` finds `(555) 123-4567` and `+49 171 1234567` finds `0171 1234567`. The calling code is known by the `+` or `00` before it; without one only Turkey's 90 and North America's 1 are. Until #19770 only Turkey's code was dropped.

## Which pieces are joined?
- `pg_list_search_phone_words()` (`includes/fn/list_paging.php`): neighbouring pieces of digits and phone separators that make ten digits or more, nine with a calling code before them (`+298 123 456`), eight when the first piece is a short area code with its 0 (`030 123456`); a `+` begins a new number. "Ali 0532 000 00 01" is a name and a number.
- A piece that is a whole number by itself takes only a country code or 0 before it, so a postcode beside a number stays a word.
- Eight or nine digits with neither ("20 12 34 56", Denmark) stay words, as "123 456 789" may be a tax number; each word still has to match, so the number is found when it is stored in the same groups or with none.
- Quoted phrases and `!words` are left alone; to leave a number out, quote it: `!"0532 000 00 01"`.

## What must every reader of the box use?
- `pg_list_table_search_terms($source, $search)`, never `pg_list_search_terms()` alone: the rows action, the Excel export and `pg_list_table_selection_where()` have to agree, or Select all acts on rows that are not shown. `tests/list_phone_words_test.php` pins it.

Related: docs/memory/core/address-written-differently-hunt.md, docs/memory/ui/list-table-select-all.md
