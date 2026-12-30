---
name: panel-turkish-terms-2
description: The Turkish panel says "siz" to its reader; more Turkish words (shipping method, Site Log lines, Cloudflare values, private label, gift card, Workspace agent), continued from panel-turkish-terms
module: cloudflare_tools
---

## Does Turkish say "sen" or "siz" to the reader?
- "Siz", in the panel and on the site alike. Owner (2026-12-23, poll 411): "Her yerde 'siz'". A sentence that speaks to the reader is "seçin", "Kaydettiğinizde …", "sizi bekleyen"; a button's own word stays short ("Kaydet", "Sil", "Ekle").
- Before, about 180 values said "sen" (the dashboard, the designer's hints, the tips) beside "siz" on one screen.
- `tools/check_lang.php` refuses a Turkish value with "sen", "seni", "sana", "senin", "sende" or "senden" as a whole word (`TONE`); a quote or a greeting between friends is let through by its key in `pg_lang_tone_allowed()`. Verb endings ("istersen", "sayfan") are not checked: read them.

## Which word does the panel use? (continued from [[panel-turkish-terms]])
- Dashboard: "Pano" wherever the screen is named; "Panel" names the whole panel (`workflow/decisions-made-product-241.md`).
- Shipping method: "nakliye yöntemi" everywhere (headings, sub-headings, messages; #4112, #4263). "gönderim" stays only in "gönderim tarihi ayarlaması" (Ship Date Adjustment) and "gönderim kesintisi".
- Site Log file lines: one pattern, "dosya ({var:1}) oluşturuldu / düzenlendi / silindi / Yapıt Tuvali'nde oluşturuldu"; never "dosyası (x)" or "(x) dosyası" (#4263).
- Private Label Branding card (Site Settings › Appearance, administrators only): "Özel Marka Kimliği"; its switch "Enable private label branding" ("Özel marka kimliğini etkinleştir"), the logo hint "Leave blank to use the default Pinegrap logo". The administrator's Appearance description names all four cards; "Dashboard" in a description is "Panel kartı", the card title "Panel" (#4263).
- Gift card "Original Amt": "İlk Tutar"; commission frequency "One-Time": "Tek seferlik" (#4263).
- Workspace agent: "ajan". The keys `Agent`, `Agents`, `Agent Card` and `Our Agents` are the real-estate template's estate agents ("Danışman", "Danışmanlar"), so the Workspace takes keys of its own: `The agent` ("Ajan") and, for the list in Site Settings, `Assistants and agents` ("Asistanlar ve ajanlar"); under `Agents` a card was headed "Danışmanlar" (#8413, `tests/workspace_agents_test.php`).
- `The agent` also stands where an agent has no name or handle to show: the @ picker and the tag of an agent with no name, the request line of an agent whose row is gone, the agent routes' not-found text (#8454). It labels the Agent field of the flow canvas's Ask an agent box too (`fl_agent` in `flows.php`, #8614). Under `Agent` they read "Danışman".
- `tests/workspace_agent_word_test.php` fails on any file under `includes/workspace/` that asks for one of the template's four keys.

## How are Cloudflare setting values shown?
- Cloudflare Tools' notice and Site Log line after a toggle print the value through `pg_cloudflare_setting_value_label()` (`includes/fn/cloudflare_tools.php`): on/off, under_attack, essentially_off, low, medium, high become lower-case `lang()` words ("açık", "saldırı altında", "orta" …); an unknown value is shown as Cloudflare sent it. They printed the raw API value before (#4263). Test: `tests/cloudflare_setting_values_test.php`.

Adding or changing a value: `php tools/tr_add.php [--replace]` only (`lang-files.md`).
- A sentence that names a button or a choice in quotation marks quotes its Turkish as the screen draws it: “Göreve dönüştür”, “Yakınımdakiler”, “Gezme isteyin”, “Boşsa şunu yaz”, “Hiçbiri”. Rewording a label means searching `includes/local/tr/` for the English label in quotes (`tests/turkish_quoted_buttons_test.php`).
