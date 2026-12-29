---
name: food-laboratory-hunt
description: Bug hunt of a laboratory testing food and water (2026-12-29, #23240): results typed or imported into a Data table, small figures, quote, invoice, reports; what was fixed, what read clean, what is left
module: sheet_read
---

## Which walk was it?
- On a sandbox in Turkish, 1,440 and 390 px: samples and results in a Data table (names twice, day and hour, temperature, "0,0004", "<10", a formula against the limit), an Excel file of results, a quote accepted by its link, an invoice of fourteen sample lines, a line taken back, the invoice's e-mail, a report file in a customer's private folder.

## What was fixed?
- A figure typed with more decimals than its Number or Money column keeps was rounded and saved: 0,05 in a column of whole numbers became 0, and the formula beside it judged the 0. It is refused in words now (`workflow-tables-numbers.md`, #23245).
- A figure under 0.0001 of an Excel file was refused by the import, or made the column text: Excel stores it as `4.0000000000000003E-5` (`platform/sheet-read-dates-numbers.md`).

## What went to an issue, its file held by an open PR?
- #23267: a flow's text says `4.0E-5` for a cell of 0.00004.
- #23268: Site access takes no `0,05` as a limit on a comma site, and its refusal names `1.0E-5`.

## What read clean?
- `4,2`, `6.5`, `1.250`, `62,5`; "<10" as a text; six decimals; two samples of one name; the download, the keys and the type change of small figures.
- Quote: the link signed out at 390 px, accepted. Invoice: fourteen lines on the paper, found by a sample's number, its e-mail with the PDF, one line taken back as a return invoice, the account's statement after it.
- A receipt against the invoice or as a deposit: the form offers both.
- A report in a private folder: signed out goes to the sign-in, another customer gets 403 and does not find its name in the file list, its own customer reads it.

## What is left?
- A file's import still rounds to the column's decimals without a word: refusing would lose the row.
- A flow's sum or average keeps six decimals (`ws_flow_derived_number()`).
- Not built: who changed a cell and when (an inspector's question), a colour by rule on a cell, an order number of its own on an invoice typed by hand (its notes hold it).
- Not walked: the flow that tells of a bad result, the site's sample form, labels, the year's figures and exports.
