---
name: tax-zone-shared-form
description: The tax zone screens share includes/forms/tax_zone_form.php: wide layout with a Summary, options, links; a blank name is refused and redrawn; states under the country's shown name
---

## What is shared?
- `includes/forms/tax_zone_form.php` (loaded with `require_once(PG_FUNCTIONS_DIR . …)` after `init.php`): `pg_tax_zone_form_cards($values, $country_options, $state_options, $errors = array(), $status_rows = '')` (the form column with the Options, Countries and States cards; `$values` null on create, the name box always `required` with a placeholder; and the sticky status column), `pg_tax_zone_form_status_row()`, `pg_tax_zone_form_layout($cards, $buttons)` (the row with the sticky save bar), `pg_tax_zone_form_choices($tax_zone_id = 0, $selected = null)` (country and state options, a zone's own links or the posted ids selected), `pg_tax_zone_form_post_values()`, `pg_tax_zone_form_name_error()` and `pg_tax_zone_form_save_links($tax_zone_id, $_POST)` (the posted country and state links inserted). PR #2587.
- A screen keeps its gates (`validate_user()`, `validate_ecommerce_access()`), the edit screen's not-found guard and record load, the form tag, buttons (edit adds Delete), the edit screen's hidden `id`, the INSERT / UPDATE, the edit screen's link delete before a save or a delete, the log line and the redirect.
- The fields' names and the No country mark: `tax-zone-no-country-mark.md`.

- The help line under States, another zone on the same places, and the list's notices after Create, Save and Delete: `tax-zone-overlap-notice.md`.

## How is the screen laid out?
- The product_builder pattern (`ui/edit-screen-wide-layout.md`, B11): form column, sticky status column, sticky save bar. The Summary shows the name, the rate (`pg_tax_zone_form_rate_label()`: as the All Tax Zones list writes it, the panel's separators and the localized `{var:1}%`, TR "%8,25"; empty while no rate is typed; the live script fills the span's `data-template` with `data-decimal`) and the number of picked countries and states, and follows the fields as they change (the selects through jQuery `change`, `ui/pg-field-wrappers.md`); edit adds Last Modified (`tax_zones.timestamp` and `user`, through `pg_list_when()`: "A moment ago by admin"). Edit's Delete is `formnovalidate`, so an emptied name or rate box does not block it in the browser.

## Is a blank name refused?
- Yes (#4713, PR #4883), as on the shipping zone form (`zone-shared-form.md`): `pg_tax_zone_form_name_error()` refuses an empty or spaces-only name; the screens read the post through `pg_tax_zone_form_post_values()` (name trimmed, rate as typed) and draw the form again with what was typed, the posted countries and states selected and "Enter a name." under the name; nothing is written. Edit's delete is never held back. The trimmed name is what is stored. Before, a nameless zone was written and listed as an empty row of All Tax Zones.
- A blank or unreadable rate is still refused afterwards with `output_error()` (`parse_tax_rate()`); the box is `type="number" required`, so a browser rarely sends one.

## How are the options ordered and named?
- Countries: `pg_geo_country_label()` and `pg_geo_sort_by_label()` (`commerce/country-names-display.md`).
- Countries and States: `pg_tax_zone_form_choices()` names them through `pg_zone_form_labels()` (`zone_form.php`), as the shipping zone form, the overlap box and All Tax Zones do: the panel's language, a state as "Country: State" ordered by its country's shown name, two rows of one name told apart. Before the tax zones hunt (2026-12) the tax form had its own `pg_tax_zone_form_state_items()` and wrote two "Vatikan" rows alike; before #4713 it used the stored English name ("Turkey: Adana").
- `pg_tax_zone_form_option_list()` (pure) keeps the given order with the zone's own selected in place; unlike the shipping zone form, selected options are not moved first. Tests: `tests/tax_zone_form_test.php`.

## What does a posted link list accept?
- `pg_tax_zone_form_link_ids()` (pure): the non-empty scalar values as text; a posted value that is not a list gives none instead of a foreach warning.
