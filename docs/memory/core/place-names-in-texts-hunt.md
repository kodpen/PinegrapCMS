---
name: place-names-in-texts-hunt
description: Bug hunt of texts that send the reader to a screen, tab, button or setting by a name the panel does not draw, in English and inside the four translations; the test that holds the paths, what was left
---

## How does a text name a place?
- As the panel draws it: a path "Site Settings › <category> › <card>", each step the label's own words; a system tool is "System tools › Connections", a list of the Shipping menu "Shipping › All Currencies", the files "File Manager", a designer pane "Settings › Theme".
- A translation holds the label's translation, not a second word for it: "Paramètres du site › Fonctions" because the category reads "Fonctions". The sentence is corrected, never the label.

## Which places were named wrongly in English (#23449)?
- Accounts of carriers, WhatsApp and Paraşüt: they are set up in Connections, not in "Settings" or a card of the Communication settings.
- ERP settings: Site Settings › Accounting › Documents, Foreign currency and so on. The *right* "Change ERP settings" and the title of `erp_settings.php` keep their words; the PDF templates are on the Document Templates screen.
- Commerce settings: Site Settings › Ecommerce › Store or Payment methods; currencies are under Shipping.
- The agents and Claude cards: Site Settings › Assistants and agents › Workspace agents, › Claude. Labels of tasks: Site Settings › Team and working hours.

## Which translations named a label by another word?
- German: Katalog-Manager, Arbeitsbereich (not Workspace), Verborgen, Bundles, Redaktion, „Meine Registrierungen“. French: Fonctions, Espace de travail, Révision, Mes articles. Spanish: Page Design Studio (the label stays English there), Gestor del catálogo, Características. Turkish: Çalışma Alanı, İzinler, Yedeklemeler, Girdi.
- Outside services' own English names (Meta, Trendyol, Cloudflare, Xero) stay as the service shows them.

## What holds it?
- `tests/panel_place_names_test.php`: the step after "Site Settings ›" is a category of `includes/settings/registry.php`; in all four languages a path is written in the labels' own words (a sentence may add an ending after the label); the old names stay out.
- Only paths with › of Site Settings, System tools, Shipping and File Manager are held: a label quoted alone cannot be, because one English word is often several labels (Listings, Desks, Applications) and an inflected name looks wrong to a script.

## What is left?
- "Applications" is one key for the programmes' applications and for apps that call the API; German, French, Spanish and Turkish carry the second meaning on both. "Desks" is the same in French. A label needs a key of its own there.
- Spanish calls the Artifact Canvas "Lienzo de artefactos" in about 40 sentences while the label stays English.
- `ws_claude_routine_text()` still says "Workspace Settings": its words are hashed into the instructions version (`workspace/workspace-settings-place-names.md`).
