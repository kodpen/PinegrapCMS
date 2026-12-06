---
name: design-template-features
description: A template's `features` list (TF1): the switch names, Publish switching on those off and its sheet listing them first, how a second set-up joins, the test
module: design_template_publish
---

## What does a template's `features` hold?
- A top-level list in `includes/design_templates/<id>.php`, e.g. `'features' => array('calendars', 'tickets')`: the switches of Site Settings › Features (or the shop) the template needs. `requires` is unchanged and still hides a template or skips a page.
- Names (`pg_design_template_feature_names()`, the Modules board's row keys): commerce, forms, calendars, workspace, courses, tickets, ads, auto_dialogs, sharing, site_push, maps, page_clicks.
- Left out: accounting (its own category switches it, with its set-up), content_approval (holds editors' saves; designers and administrators only), mobile (turns the page cache off).
- `tests/design_template_features_test.php` reads every shipped file: a name outside the list, a wrong case, a non-string or a `features` that is no list fails (`pg_design_template_features_unknown()`).

## What does Publish do with it?
- The Publish sheet of a design opened from a template and never saved (`sdDesign.styleId` 0) asks `designer/template_setup` and lists what it sets up above the pages under "Publish also sets up the site": one line per switch that this install has and is off.
- "Publish selected" posts `template_setup` with `run` first, then the save, whatever the set-up answered. The result view lists what was done under "Set up on the site". One Site Log line names the switches.
- A switch is turned on, never off, through the saver Settings › Features uses (config column or the module's `*_switch_save(true)`). Only a role 0 to 2 user (Features' gate) gets a preview or a run.
- The sub-action is in `pg_page_cache_panel_sub_actions()` 'dirty': a switch changes site output.

## Do a template's shop pages open on a site whose shop is off?
- No: opening a template skips every page and widget whose `requires` is unmet (`_pg_tpl_requirement_met()`, which reads `ECOMMERCE` of the request), and the `features` run comes later, at Publish or after `install_design_template.php` installs the pages.
- So Market, Courses, Charity and Salon on a shop-off site switch the shop on at Publish with none of their shop pages (#13488). Whether `features` should count as meeting `requires`, or Publish should not switch on a feature whose pages were left out, is open with the architect (PR for #13488).

## Why does the sheet call it, not the save?
- `includes/designer_screen.php` and `style_designer.src.js` were held by an open PR when this was built (TF1); the sheet's script (`pg_designer_publish.js`) carries its own small post and the words come with the server's answer.
- So Save on a draft tab or Ctrl+S on a never-saved template design switches nothing; a later step can call `pg_design_template_publish_run()` from the first save of a template design.
- A site installed with a template (`includes/install_design_template.php`) runs the set-ups as its administrator since TF2. Migration (`site_migration.php`) does not: it moves a site's own designs, not a new one.

## How is a second set-up added?
- One entry in `pg_design_template_publish_setups()` beside 'features': `preview($tpl)` and `run($tpl, $user)`, each returning items `setup`, `key`, `icon` (`bi-…`, else the toggle), `label`, `line`, and `note`, the line under the preview when it has items. A run does only what is missing, so a second run does nothing. The sheet draws any set-up's items. The second is 'booking' ([[design-template-booking]]).
- A run also notes the template for the set-up journey (`pg_launch_journey_template_noted()`).

Related: docs/memory/designer/design-templates-file-format.md, docs/memory/designer/design-template-install-gaps.md, docs/memory/ui/settings-features.md, docs/memory/designer/designer-publish-sheet.md
