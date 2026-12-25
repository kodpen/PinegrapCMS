---
name: panel-in-german-hunt
description: The German panel read screen by screen (2026-12-22): which wordings were wrong and why, how a joined name and a relative time are written, what read clean, what was left
module: software_languages
---

## What was looked at?
- About 105 screens with the showcase records at 1440 and 390 px, light and dark, their texts read beside the English (long help texts by their first lines) and every box measured against the English panel: dashboard, orders, returns list, products, offers, contacts, pages, forms, comments, calendars, Workspace (Today, a channel, tasks, Work Calendar, Planning Board, notes, data tables, a flow), ERP, users, Site Settings, reports, visitors, connections, application access.

## Which words said something else?
- A short key was translated without its screen: Quarter "Viertel" (a fourth), Break before "Umbruch" (a line break; it is a booking's pause), Petrol "Benzin" (a colour), No box "Kein Feld" (a mailbox), Sales line "Verkaufshotline", Jobs "Aufträge" (orders), Add a country code "Ländervorwahl" (a dial prefix), Cover days "Vertretungstage", spent (time) "ausgegeben" (money).
- One thing had several names: a shop offer (Aktion, Angebot), a return invoice (four words), a purchase order (two), a theme ("Thema" is a topic). The term list has the one word.
- A text that names a button quotes its label: the firewall's modes are „Überwachen“ and „Sperren“.

## How is a joined name written?
- A name joined into a sentence keeps its own form, so no word before it may ask for a case: "Neu: {var:1}", "Mehr zu „{var:1}“", "{var:1}-Anwendung einrichten". "{var:1} erstellen" gave "Automatischer Dialog erstellen".

## How is a relative time written?
- `get_relative_time()` gives "ago" and "from now" as the second value; German puts "vor" or "in" first: "vor 13 Min.", "in 3 Std.", "vor 6 Tag(en)". Min. and Std. have no plural.

## Which faults were not of the wording?
- Connections' rows (`.connections-row-side`): on a phone the state and the button wrap; "Unter Verbindungen verbinden" was cut in Site Settings > SEO.
- Visitors, channel table: the column has its own key "Share of visits"; "Share" is the button's verb.
- A flow's "At a time" box writes 23.12.2026, not the stored 2026-12-23.

## What was left?
- `ERP` and Visitors write a number date as the site's Date Format setting says (22/12/2026); amounts carry their sign where the panel's language writes it ([[currency-sign-by-language]]).
- Not opened: dialogs behind buttons, the designer beyond its start screen, the Artifact Canvas, a return's own screen, courses.
- `tests/lang_pack_german_words_test.php` keeps the wordings above.
