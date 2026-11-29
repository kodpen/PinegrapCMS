<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > SEO, the rows drawn open: the parts they are built of. A
 * pg-switch with one line of help, a group's label, a code field folded
 * under its name with "Empty" or its line count, a colour as a swatch with
 * its value. Pure but for lang().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A pg-switch with its label and at most one line of help, posting 1 under
 * its name as the old switch did.
 *
 * @param string $name       the field's name and id
 * @param bool   $on         it is on
 * @param string $label      plain text
 * @param string $help       plain text, '' for none
 * @param string $attributes more attributes of the input, already escaped
 * @return string HTML, a column of the card's row
 */
function pg_seo_settings_switch($name, $on, $label, $help = '', $attributes = '')
{
    return '
                    <div class="col-12">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($on ? ' checked="checked"' : '') . ' id="' . h($name) . '" name="' . h($name) . '"' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . $attributes . '/>
                            <label class="pg-text-2" for="' . h($name) . '">' . h($label) . '</label>
                        </div>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '') . '
                    </div>';
}

/**
 * A group's label across the column.
 *
 * @param string $label plain text
 * @param string $id    the anchor an old link names, '' for none
 * @return string HTML
 */
function pg_seo_settings_group($label, $id = '')
{
    return '
                    <div' . (($id !== '') ? ' id="' . h($id) . '"' : '') . ' class="col-12"><h3 class="pg-group-label mb-0">' . h($label) . '</h3></div>';
}

/**
 * How many lines a code field's text holds; blank lines at its end are not
 * counted, an empty or blank text holds none.
 *
 * @param string $text
 * @return int
 */
function pg_seo_settings_code_lines($text)
{
    $text = rtrim(str_replace(array("\r\n", "\r"), "\n", (string) $text));

    return ($text === '') ? 0 : substr_count($text, "\n") + 1;
}

/**
 * A code field's state as its fold says it: "Empty" or "3 lines".
 *
 * @param string $text
 * @return string plain text
 */
function pg_seo_settings_code_state($text)
{
    $lines = pg_seo_settings_code_lines($text);

    return ($lines === 0)
        ? lang('Empty')
        : lang(array('string' => '{var:1} line{suffix:1}', 'vars' => $lines, 'suffix' => ($lines === 1) ? '' : 's'));
}

/**
 * A code field folded under its name, the fold saying "Empty" or its line
 * count. The field keeps its label (read by a screen reader, hidden on
 * screen: the fold's name is the one shown) and its name and id.
 *
 * @param string $id    the textarea's name and id
 * @param string $label plain text
 * @param string $text  the field's value
 * @param string $more  HTML after the textarea: its editor, a line of help
 * @return string HTML, a column of the card's row
 */
function pg_seo_settings_code_fold($id, $label, $text, $more = '')
{
    return '
                    <div class="col-12">
                        <details class="pg-seo-code" id="' . h($id) . '_fold">
                            <summary class="d-flex flex-wrap align-items-baseline gap-3"><span class="pg-field-label">' . h($label) . '</span><span class="pg-text-meta fg-secondary">' . h(pg_seo_settings_code_state($text)) . '</span></summary>
                            <div class="mt-3">
                                <label for="' . h($id) . '" class="visually-hidden">' . h($label) . '</label>
                                <textarea name="' . h($id) . '" id="' . h($id) . '" class="form-control">' . h($text) . '</textarea>' . $more . '
                            </div>
                        </details>
                    </div>';
}

/**
 * A colour as a swatch with its value beside it, the swatch edged so that
 * white is seen on the card (settings-card-shared-style). The value follows
 * the swatch as it is changed.
 *
 * @param string $name  the field's name and id
 * @param string $label plain text
 * @param string $value #rrggbb
 * @return string HTML, a column of the card's row
 */
function pg_seo_settings_swatch($name, $label, $value)
{
    return '
                    <div class="col-12 md:col-6">
                        <div>
                            <label for="' . h($name) . '" class="form-label">' . h($label) . '</label>
                            <div class="d-flex align-items-center gap-3">
                                <input type="color" name="' . h($name) . '" id="' . h($name) . '" class="form-control form-control-color pg-seo-swatch" value="' . h($value) . '" oninput="this.nextElementSibling.textContent = this.value.toUpperCase()"/><span class="pg-text-meta font-monospace" aria-hidden="true">' . h(strtoupper($value)) . '</span>
                            </div>
                        </div>
                    </div>';
}
