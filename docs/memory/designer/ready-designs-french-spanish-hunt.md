---
name: ready-designs-french-spanish-hunt
description: Bug hunt of every ready design's visitor pages in French and Spanish (2026-12-28): English day names, dollars, bare figures, words in another sense; what read clean, what was left
---

How it was read: a new site for France and one for Spain (euro), all the ready designs published on both, every page fetched signed out and signed in, the scripted ones at 390 px in a browser.

## What was fixed?
- A design's date that names its day or month (`D`, `l`, `M`, `F`) was English on every page: "Wed 30" on a French ride. `pg_form_date_written()` writes the page's language while a page is drawn (form-mail-absolute-dates.md).
- The Car Dealership's six sample cars cost "$21,900" on every site: a price per currency now (design-template-sample-figures-words.md).
- Ratings, counts, percents and beer strengths written bare ("4.9", "2,400+", "87%", "24/7") in 19 designs go through `lang()`.
- One translation in two senses. The word was wrong for its only use, so it was replaced: Fillings (es "Empastes", a tooth's), Climbing (rock climbing, over a height in metres), Lifespan (es "Vida útil"), Bars (fr "Barres"), guests and per guest (persons in both), Any room that is free (fr "salle" in a hotel).
- Where another screen needs the other sense, the design took its own key: Room view (was View), Choose your room… (Choose a room… stays a hall's), On stage (Live), Check-in at the port (Check-in), Sociable and Social event (Social), Position applied for and Vacancy (Job). Test: `tests/design_template_words_french_spanish_test.php`.
- 88 Spanish texts of the designs wrote "1,200" and "4.9" beside the shop's "1.100,00 €": they take the shop's marks. Versions and product names (iOS 18.1, WCAG 2.2) stay.
- The Theatre's seat prices ran 21 px off a 390 px phone in French: "Taxes comprises" stood in a line that may not wrap (`text-nowrap`). Home, Visit and Production.
- The brewery's club releases wrote "9.5% ABV" bare.

## What read clean?
- No English sentence, no raw token (`^^`, `{var:1}`) and no English month on a signed-out page; the page's `lang` is right on all.
- The 25,132 texts the designs use: figures and times agree between the key and both languages.
- Width at 390 px of every public page: a wider page for a moment is an entrance effect (Playground's About page), so measure after it has settled.
- Money the shop writes ("1 100,00 €", "1.100,00 €"), dates in digits, calendars with their weekdays, booking pages without a service, empty carts, calendars and lists.

## What is so by rule?
- "il y a 2 heure(s)", "hace 2 hora(s)": a count takes "(s)" in both packs (lang-pack-french-terms.md, lang-pack-spanish-terms.md).

## What was left?
- Sample prices written as text (`lang('$80')`: clinic, salon, cafe, law, realestate, portfolio, appstudio) follow the language, and French and Spanish have only the dollar: a euro site reads "80 $". Needs a decision on what they follow.
- The other Spanish texts (panel, about 170) still mix "1,200" and "1.200". The software's form is 1.234,56, but 1,234.56 for a store in Mexico, Peru and eight more countries (`pg_number_sample_for_country()`): a text has one form and reads the other way there.
- `Guests` is "Huéspedes" (a hotel's) in every design in Spanish, also over a wedding's or a cafe's count; the panel's guest lists read the same key.
