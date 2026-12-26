---
name: privacy-rules-card
description: Privacy centre › Retention rules view (?view=rules): switch rows, which rules show, the forms' fold, the interval, Dry run with its effect lines, the yes; anchor privacy-rules
module: privacy_centre
---

## Where is it?
- Contacts › Privacy centre, view Retention rules (`privacy_centre.php?view=rules`, the middle segment): the card "Retention rules", `id="privacy-rules"`, and nothing else; no toolbar. A link to the rules targets `privacy_centre.php?view=rules#privacy-rules`: the save's redirect, a row's Dry run (`?view=rules&dry_run=<key>#privacy_rules_dry_run`), the dry run's Close, Site Settings › How long we keep data's Change. The dry run's block is `#privacy_rules_dry_run`.
- A save's notice or error stands between the segments and the card.
- Drawn by `pg_privacy_centre_rules_card()` and `pg_privacy_centre_dry_run_card()` (`includes/fn/privacy_centre.php`); the work is `includes/fn/privacy_retention.php` (`privacy-retention-rules.md`), only called.

## How is it put together?
- One form: a switch row (Design examples › Switch rows) a shown rule of `pg_privacy_rules_catalogue()`, its name from `pg_privacy_rules_labels()['rules']`, its line the state, a pill, Dry run (quiet, only when on), the period field with its unit, the switch. A rule the catalogue gains (VS1b's `volunteers`) gets a row with the hourglass tile.
- State words, the same as Site Settings › How long we keep data: "Off: kept until deleted"; "On, waiting for a dry run and your yes: kept until deleted" with an amber "Waiting for your yes"; "Runs every night" (or every N days) · last run, teal "Running" (`pg_privacy_centre_rule_state()`).
- Customer conversations has three ticks under its row: E-mail, SMS, WhatsApp.
- Under the rows one line of what no rule removes (P8) and one of Customer conversations; the Amazon orders and TikTok Shop orders lines only with their rows.
- Then "Each form's own period", the look's folded sub-row (`pg_sub_fold()`, id `privacy_rules_forms`, closed, its state the count of forms): forms with submissions or a stored period (`pg_privacy_centre_rule_forms()`), empty follows the rule, 0 keeps the form; a long form name wraps and the field keeps its width. Then "Run the rules every" (days, 1 to 183) and Save, the view's fill button.

## Which rules have a row?
- Every rule but one bound by its catalogue `needs` to a provider or a table, shown only while on or while the site holds what it works on: `core/privacy-rules-shown.md`.

## How do the dry run and the yes work?
- Skips are named by `pg_privacy_rules_labels()['skips']`, "Open privacy request" too (`privacy-request-holds-erasure.md`).
- Dry run is a GET (`?dry_run=<key>`), the stored rule, nothing written: `pg_privacy_rule_dry_run()`. Shown as effect lines (Design examples › Confirm with its effects, `pg_privacy_centre_dry_run_effects()`): how many records reach the period and how many of the first 200 were checked, what goes by erase entry (`pg_privacy_erase_labels()`), who is left alone by skip and up to five sample ids linked to their screen (`pg_privacy_centre_rule_sample_url()`).
- While the rule waits, "Yes, run this rule" (danger) posts `action=rules_approve` to `pg_privacy_rule_approve()`; it is offered with zero records too, so a rule may be approved before anything is due.
- Who: `pg_privacy_rules_may_change()` (role <= 2). Another role sees the fields disabled, no Save, no yes, and one line saying who changes them. The token is checked before either write.

## Tests and what was not run?
- `tests/privacy_centre_test.php`: the views and their links, which rows show, the fold, the state words, the effect lines, the sample screens, the card's field names and anchor, the yes only for the role that may change, the screen calling the rule functions after the token check.
- PC1 (2026-12-02) opened on a sandbox: three views, a save, a dry run, Close, Site Settings' Change links, at 1440 and 375 px, light and dark.

Related: [[privacy-retention-rules]], [[privacy-centre-screen]], [[privacy-rules-shown]]
