---
name: block-rule-fixes-earlier
description: Upgrade step 11.0.343 runs the block rule list again for eight rules corrected before it existed (Campsite marker first); the 'with' and 'without' keys; how the rules' history is scanned
module: designer_block_rule_fixes
---

## Which rules came with the second step?
- `pg-campsite-marker`, `pg-cn-stages` (#8997), `pg-appstudio-switch` (#17457): text on the primary fill. `pg-clinic-rota` (#13984), `pg-filmstudio-scope` (#8739), `pg-bakery-cake` (#8715), `pg-campsite-area` and `pg-campsite-plot` (#8301). Each had one earlier text on development.
- Symptom: a design saved in between kept the old rule after 11.0.340, the Campsite marker's number and the Construction tick dark on dark in dark mode (#17717).
- A site that ran 11.0.340 before these rows gets them from 11.0.343 (`upgrade_2026_11_0_block_rule_fixes_earlier()`); any other site has nothing left for that step.

## Which row has no step of its own?
- `pg-map-list` (#19041, a place card wider than a narrow phone with large text). A site updating from a release gets it from 11.0.340; one that ran 11.0.349 before gets it when the steps run again (another beta build, Repair Software), as the list is then another one.

## What is the `with` key of a row?
- A correction that moves a part of one rule to another names the rule that took it over: `pg-campsite-plot` has `'with' => '.pg-campsite-area'`, since the area's dashed border moved from the plot's rule to the area's own.
- The old text is replaced only where the other rule's text of today is in the same User Styles. An area changed by hand has no border of its own, so replacing the plot's rule beside it would take the border away.
- The row of the rule named by `with` stands above: the list is run in order.

## What is the `without` key of a row?
- A text of a design whose own rules need the old text: where it stands in the same User Styles, the old text stays. `pg-cn-stages` has `'without' => '.pcn-mark{--bs-primary:'`: a saved Construction design lightens the primary colour in dark mode, and today's white tick would drop from 6.39:1 to 2.42:1 there.

## check_bs6.php --strict reports an old text. What then?
- An old text is site CSS and may name a v5 variable (`--bs-primary-rgb`). `/* @pg-site-output */` at the end of its line marks it as site output; the string stays byte for byte.

## How is a rule without a row found?
- Walk `git log --first-parent -m --raw` of `assets/js/style_designer*.js` (no `.min.js`; full history, `git fetch --unshallow`), read each blob with `_pg_designer_block_css_parse()`, join the files' rules after each commit and compare each rule with the commit before. 1,234 blobs take about 15 seconds in four processes.
- State at 2026-12-22: 312 rules, every corrected one in the list; `pg-campsite-marker` and `pg-cn-stages` were corrected twice. `pg-launch-colours`, `pg-delivery-map` and `pg-delivery-key` were removed with their blocks: no rule of today, so no row.

Related: docs/memory/designer/block-rule-fixes.md, docs/memory/designer/designer-block-text-on-primary.md
