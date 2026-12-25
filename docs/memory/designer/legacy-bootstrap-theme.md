---
name: legacy-bootstrap-theme
description: A Legacy design's Theme file read as a palette and a look its Bootstrap 5 trial design wears (LB7, #9328): what is read, the imported colour sheet, the files made, the card
module: legacy_bootstrap_theme
---

## Where is it?
- Under a trial design on the "Towards Bootstrap 5" card (`#ltd-theme-<legacy id>`): "Make a palette and a look from the Theme file" (POST `bootstrap_theme`, token, designers). Once made: the two colours, the fonts, and whether the trial still wears them. Module `includes/fn/legacy_bootstrap_theme.php`.
- Owner (2026-11-12, #8942): the theme becomes a palette and a look, after the pages are moved (`workflow/decisions-made-product-46.md`).

## What is read, from where?
- `pg_lbs_theme_sheets()`: the trial's Theme file (its copy), else the Legacy design's (theme_id, else the activated theme), then the trial's site sheets and inline sheets. A sheet's `@import 'X.css'` site files come right before it (`pg_lbs_theme_imports()`, comments skipped).
- Why the imports: the starting sites' `theme_modern.css` chooses its colour sheet with `@import 'FoundryGreen.css';`; its `!important` rules are the green a visitor sees, while the theme file itself names red #e31d3b.
- `pg_lbs_theme_read()` (pure), first sheet that names one wins: primary = background of `.bg-primary` or `.btn-primary`, else colour of `.color-primary` or `a` (a grey passed over), else the most used non-grey colour; secondary = background of `.bg-dark` if dark, else body text colour if dark, else #292929; body and heading fonts = font-family of `body` and `h1`.
- Within a sheet a page-wide rule beats one inside `@media` (a narrow screen's rule written first gave the palette its colour before); `@font-face` is no rule.
- Within a sheet, as the browser picks: the later rule and the later declaration win, an `!important` one over a plain one (#16949). Before, the first rule won: `a { color: #337ab7 }` copied from Bootstrap beat the theme's own link colour further down.
- Colours (`pg_lbs_theme_hex()`): #rgb(a), #rrggbb(aa), rgb()/hsl() with commas or spaces, numbers or percentages, `!important` in any case, colour names (Blue.css); an alpha under 0.6 is none.
- Fonts (`pg_lbs_theme_font()`): each name whole, quoted with its own quote or bare; an open or stray quote, an icon font or odd characters refuse the whole list (an open quote ran the look's token block on to its end).

## What is made?
- Named after the Legacy design (`pg_lbs_theme_name()`, 60 characters), or `Legacy <id>` when the name has no letter a file name keeps: an Arabic or Chinese name got "Please enter a valid theme name." and no palette.
- Make runs under the trial lock (`pg_lbs_trial_lock()`, as Make and Delete a trial design): it writes `trials.json` back, and a trial made meanwhile lost its record, a trial the card no longer offered to delete (#16949).
- A second Make (the form sent twice) finds the pair it made (`pg_lbs_theme_made_files()`), puts it back on the trial and writes no `palette-<name>-2.css`; only when a file is gone is a new pair made.
- A palette (`pg_design_palette_css()` with its pg-theme header, as the editor saves one) and a look (the default look's tokens with `--pg-font-body` and `--pg-font-heading`), both through `pg_design_theme_save_file()` named after the Legacy design; the trial's `style_palette` and `style_look` set to their `file-<id>`. Recorded in `trials.json` under `theme`.
- They stay in the Themes tab for every design and are not deleted with the trial.
- The theme's own sheets still win on the page; the palette gives Bootstrap's own parts (`--bs-primary`) the theme's colour. Then the Theme file can be taken off in the Page Design Studio, Settings (the existing Theme file select).

## Sandbox (turkish_default, home-1 set)?
- Read #47b475 (FoundryGreen), #666666, "Open Sans" body, "Raleway" headings; the trial's pages load bridge, base, the look and the palette; buttons and links stay green.

Tests: `tests/legacy_bootstrap_theme_test.php`.
