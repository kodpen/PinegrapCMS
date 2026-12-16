---
name: designer-fonts-part
description: The Google Fonts browser of the designer as the part 'fonts' (D5 part 6): what moved, what the core keeps, the host it works through
---

## What is in the part?
- `assets/js/style_designer_fonts.js` (bundle `style_designer_fonts.min.js`, part `fonts` in `pg_designer_parts()`): the `#sd-gf-modal` dialog (built on the first open, with its close button, search field and capturing Escape listener), the catalogue list (`renderGfBrowser()`), the detail with the preview and the weights (`openGfPicker()`), Add / Update / Remove. Update writes the weights only: a font turned off stays off, in its place in the list (#12025).
- The dialog is `role="dialog"` `aria-modal`, named by its title, and closing it focuses what opened it; each font row is a button (`role="button"`, `tabindex="0"`, Enter or space). The preview links the family twice: every weight (`sd-gf-preview-link`, refused whole by Google for a family missing one) and the regular face alone (`sd-gf-preview-plain`), so every family previews (bug hunt #12244).
- The list's search folds the typed words and each family alike (`gfFold()`): the capital `İ` and the dotless `ı` read as `i`, white space as one space, then lower case, so "İnter", "İBM" and "ıbm plex" find Inter and IBM Plex Sans. Before, JavaScript lowered `İ` to `i` and a combining dot and such a search found nothing (designer bug hunt). The image editor's Text tool searches the same catalogue with the same fold (`fontSearch()` in `pg_image_editor_model.js`).
- Handed to every editor (`designer_screen.php`); it runs the first time "Add a Google Font" is asked for (the Fonts section's menu, the command palette's `act_add_font`).

## What does the core keep?
- The design's font list `gfAdded`, its field (`parseGfField()`, `saveGfField()`), the Fonts section of the assets panel (`renderFontList()`), the importer's font merge and `GOOGLE_FONTS` / `injectGoogleFonts()` (the canvas needs them at open).
- `openGfModal()` is a stub: `_sdPartCall('fonts', 'open', [_gfHost]).catch(_sdPartFailed)`.

## How does the part reach the font list?
- `_gfHost` (inside `initAssetsPanel()`): `added()` the live list, `set(list)` stores a new list, saves the field and redraws the Fonts section, `catalogue()` the font names. Entry points: `open(host)` and `pick(host, family)` (the detail of one font).
- Tests: `tests/designer_parts_test.php` (`fonts` cases, the search in `test_designer_fonts_part_search_reads_turkish_i`), `tests/image_editor_google_fonts_test.php` (the Text tool's search) runs the part under Node on a fake host; `tests/designer_chrome_names_test.php` reads the close button's name in the part file.
