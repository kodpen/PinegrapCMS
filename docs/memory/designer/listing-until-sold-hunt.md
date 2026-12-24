---
name: listing-until-sold-hunt
description: Bug hunt of a property listing kept as a collection record from its first day to sold (2026-12-23, #19067): what was fixed, what held, the issues, what the software does not do
module: submitted_form_list, form_summary
---

## What was walked?
- An agency's site without a shop, on the Real Estate template in Turkish: a role 3 user with rights to the listings' folders, a Manager, a visitor at 390 px. Latitude, longitude, a PDF plan, price and rooms filters from the address, a map on the list page and a Reference field in the viewing form were added.

## What was fixed (#19067)?
- An enquiry whose answer points at a listing (a Reference, product or page field) was shown by its code: the Summary's bars and the answer columns of Submitted Forms could not say which home was asked about. They show the title now, two records of one title with the code behind; a deleted record keeps its code. The CSV Export still writes the code, which Import reads back.
- The list's search box and the field's box in the advanced filters find such an enquiry by the listing's title (`pg_submitted_form_list_reference_titles_sql()`).

## What held (tried)?
- For sale, let, For sale again, sold: the home leaves and comes back in the lists, the feed, `sitemap.xml` and the map at the next request. Its own address and `/<list>/<name>` (301) still open, with the status among its facts.
- A price put right on the record is in the filters at once; History holds each save.
- 100 old listings deleted in one action by a role 3 user: under a second, uploads and answers gone, their addresses 404 and noindex. The search box matches word by word over all columns ("eski ilan" also finds "Eski Şehir…" in the form İlanlar); the question names the number first.
- The viewing form filled from the listing's button on a phone; Edit Submitted Form and the Summary at 390 px; the lists, the record page and the feed under a second language's prefix.

## What became an issue?
- #19111: a price typed as "400.000" in an address filter is read as 400.
- #19112: a form's e-mail and a flow named the referenced record by its code; fixed (`ui/form-mail-reference-titles.md`).
- #19113: a design save drops the e-mail address of a form's choices.
- A price typed as "250.000" on a site with a decimal comma is stored as 250 (`collection-number-as-typed.md`): put to the architect.

## What does the software not do?
- A bulk change of Form Editor or Status in Submitted Forms (a new feature); Find and Replace changes an agent's name in many records, for designers and above (read only).
- A copy of a record; a second record of the same title is refused while the form has pretty addresses, also when the first is sold.
- A list of "homes in the same area as this one" (`shown record` compares codes), and a visitor's own sorting of a form list.
- Enquiries by agent, unless the enquiry itself has the agent as an answer.

## What was not tried?
- The e-mails themselves (no mail server), an online booking, twelve pictures in order, a real map tile, translated records.

Related: docs/memory/designer/design-template-realestate.md, docs/memory/designer/collection-lists.md, docs/memory/ui/submitted-forms-answer-columns.md
