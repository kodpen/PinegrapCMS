---
name: design-template-page-names
description: The address of a design template's page: plain letters in every language (menü opens as menu), who reads the name, pages made under the old accented names, the Migration that keeps names
module: designer, design_template_replace, widgets_gallery, site_migration
---

## Which name does a template's page open with?
- The template writes a word (`'name' => lang('menu')`); `pg_design_template_page_name()` puts it in plain letters: `pg_ascii_file_name()`, a space as `-`. `menü` opens as `menu`, `bilans de santé` as `bilans-de-sante`, `Größen` as `Grossen`. The letter case stays.
- A name with no Latin letter falls back to the page's key. A name in plain letters already is not touched (`_Uye[1]` stays), and `/` between the parts of a name is kept.
- Before (#17802) the word was the address as it stood, so a copied link read `/men%C3%BC`; some 60 names in Turkish, German, Spanish and French.
- Neither a template nor a language pack is changed for an address: the packs' words are shared with ordinary texts.
- `pg_design_template_open_names()` gives all of a template's names, numbered when taken. The links follow by themselves: they are `{{page:<key>}}`, filled from the same list.

## What about a site whose pages have the old names?
- Nothing renames a page or an open tab.
- "Make this the site's design" looks for both spellings: `pg_design_template_written_names()` gives the names as written, and a page called `menü` is asked about and goes to the Recycle Bin for the new `menu`.
- A tab opened before as `menü-2` gets `menü` back, not `menu`.
- The widget gallery finds a design's pages under the written name first, then the plain one (`pg_sw_template_page_map_of()`).

## Who keeps the names as written?
- The Migration: a design carried from another site is installed through a template, and its pages keep their addresses (`keep_names` of `pg_design_template_install()`).
- `page_links` (a page of the site standing for one of the template) is an existing page's own name and is never changed.

## Which test covers it?
- `tests/design_template_page_names_test.php` reads every shipped template in every panel language: names in plain letters, no two pages of one name, no link to a page that is not there.

Related: docs/memory/designer/design-template-replace.md, docs/memory/designer/design-templates-file-format.md
