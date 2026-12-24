---
name: install-asks-country-look
description: How the installer's first step asks the country (plan install-asks-country, IC2): the field under the language tiles, the line that says what the site starts with, the Summary's lines
---

## Where is it?
- The installer's first step, drawn by `pg_install_ui_language_step()` in the installer's own frame (`platform/install-screen-frame.md`). Its title becomes "Language and country"; the line under it: "The control panel is in this language, and so are the texts of a new site. The country sets its currency and time zone."
- The way "Restore a backup instead" shows no country: a backup brings its own.

## How is it put together?
- The language tiles stay first, as they are.
- Under them one field "Country": a select of the 240 countries, named in the chosen language and sorted by that name, the suggested one chosen. It is the frame's select field with its label above, as the Database step draws a field; with more than a screenful of names it takes the panel's searchable select from the Design examples screen.
- Choosing another language suggests its country again only while the person has not changed the select themself.
- Under the field one quiet line says what the site starts with, and changes with the select, from data the page already holds:
  - a country with a region file: "Starts with Turkish lira, Istanbul time, 20 % VAT and a sample shipping method."
  - any other: "Starts with Swiss franc and Zurich time. Taxes and shipping are set up after installation."
- The time zone in that line is the browser's (`Intl.DateTimeFormat().resolvedOptions().timeZone`), posted in a hidden field; without script the country's first time zone is used and named.
- A field error sits under the select in the frame's error line, as the language's does.

## What does the Summary show?
- Three lines in its list, after the language: "Country", "Currency", "Time zone". The installer's result names the same under "Words and region".

## What is opened on a sandbox?
- German with Germany (after IC3) and with Switzerland; Turkish with Türkiye; English with a browser set to `en-GB`; the select changed by hand, then the language changed; script off; 1440 and 390 px, dark. Each time the new site's Site Settings and a product's price are read for the currency, the time zone and the tax.

Related: docs/memory/plans/install-asks-country.md, docs/memory/platform/install-screen-frame.md, docs/memory/platform/install-five-steps.md
