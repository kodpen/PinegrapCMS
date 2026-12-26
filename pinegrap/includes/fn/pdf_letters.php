<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The letters a PDF cannot draw. The font that comes with the PDF library
 * (DejaVu Sans) has the Latin, Greek, Cyrillic, Arabic and Hebrew letters and
 * none of the Chinese, Japanese, Korean, Thai or Indian ones, which come out
 * as empty boxes. A store is told so before a document is downloaded or
 * sent, with the part that holds them, and is pointed to the browser's print,
 * which draws with the computer's fonts.
 *
 * Which letters the font has is asked of its own list (pg_pdf_font_draws()),
 * never of a list of languages.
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
 * Ranges the font holds without a gap: a text of these alone is answered
 * without opening the font's list. Pure.
 *
 * @return array list of array(first, last)
 */
function pg_pdf_letters_common()
{
    return array(
        array(0x20, 0x7E), array(0xA0, 0x2E9), array(0x300, 0x34F), array(0x38E, 0x3A1), array(0x3A3, 0x525),
        array(0x531, 0x556), array(0x561, 0x587), array(0x5D0, 0x5EA), array(0x621, 0x63A), array(0x640, 0x655),
        array(0x660, 0x670), array(0x679, 0x6BF), array(0x10D0, 0x10FC), array(0x1E00, 0x1EFB), array(0x2000, 0x2064),
        array(0x20A0, 0x20B5), array(0x2190, 0x2311),
    );
}

/**
 * The letters of a text that a PDF would show as an empty box, or leave out
 * of a name: each once, in the order they are met. Not among them: control
 * and format signs, marks that sit on a letter, emoji (taken out of the
 * document on purpose) and the right-to-left letters drawn by their nearest
 * (pg_pdf_rtl_nearest()). Pure.
 *
 * @param string   $text
 * @param callable $draws  whether the font has a character
 * @return string[]
 */
function pg_pdf_missing_letters($text, $draws = 'pg_pdf_font_draws')
{
    static $common = null;

    if ($common === null) {
        $common = '\x00-\x1F';
        foreach (pg_pdf_letters_common() as $range) {
            $common .= sprintf('\x{%X}-\x{%X}', $range[0], $range[1]);
        }
    }

    // Above U+FFFF only letters count: the rest are emoji and pictures.
    if (!preg_match_all('/[^' . $common . '\p{M}\p{C}\p{Z}\x{10000}-\x{10FFFF}]|(?=[\x{10000}-\x{10FFFF}])\p{L}/u', (string) $text, $found)) {
        return array();
    }

    $missing = array();

    foreach (array_unique($found[0]) as $letter) {
        // The PDF writer knows no character of four bytes, whatever the font.
        if (strlen($letter) < 4) {
            if ($draws($letter)) {
                continue;
            }

            $code = pg_pdf_rtl_codes($letter)[0];
            $near = pg_pdf_rtl_nearest($code);

            if (($near !== $code) && (($near === 0) || $draws(pg_pdf_rtl_text(array($near))))) {
                continue;
            }
        }

        $missing[] = $letter;
    }

    return $missing;
}

/**
 * The words a rendered document shows, without its head, styles and tags.
 * Pure.
 *
 * @param string $html
 * @return string
 */
function pg_pdf_document_text($html)
{
    $text = (string) $html;

    foreach (array('/<!--.*?-->/s', '/<(head|style|script|title)\b.*?<\/\1\s*>/is') as $pattern) {
        // null: the text is past the limits of the expression.
        $text = preg_replace($pattern, ' ', $text) ?? $text;
    }

    return html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Whether a character is drawn, for a document whose template brings a font
 * of its own (@font-face): the PDF's font or one of the template's has it. A
 * font is read where the renderer reads it, a file of the software directory
 * or one written into the template (data:); any other is not loaded there
 * either.
 *
 * @param string $html
 * @return callable  'pg_pdf_font_draws' for a template without such a font
 */
function pg_pdf_letters_template_draws($html)
{
    $maps = array();

    if ((stripos((string) $html, '@font-face') !== false)
        && preg_match_all('/@font-face\s*\{[^}]*\}/i', (string) $html, $faces)
        && preg_match_all('/url\(\s*(["\']?)(.*?)\1\s*\)/is', implode(' ', $faces[0]), $urls)) {
        foreach (array_unique($urls[2]) as $url) {
            $map = pg_pdf_letters_font_map($url);

            if ($map) {
                $maps[] = $map;
            }
        }
    }

    if (!$maps) {
        return 'pg_pdf_font_draws';
    }

    return function ($character) use ($maps) {
        $code = pg_pdf_rtl_codes($character)[0] ?? 0;

        foreach ($maps as $map) {
            if (!empty($map[$code])) {
                return true;
            }
        }

        return pg_pdf_font_draws($character);
    };
}

/**
 * The characters of a TrueType font a template names, as code => glyph.
 *
 * @param string $url
 * @return array  empty when the renderer would not load it
 */
function pg_pdf_letters_font_map($url)
{
    $autoload = PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php';
    $temporary = '';

    if (!is_file($autoload)) {
        return array();
    }

    if (preg_match('/^data:[^,]*;base64,(.*)$/is', (string) $url, $data)) {
        $temporary = (string) @tempnam(sys_get_temp_dir(), 'pg-font-');
        $path = (($temporary !== '') && (file_put_contents($temporary, (string) base64_decode($data[1])) !== false)) ? $temporary : false;
    } else {
        $path = realpath((strncmp((string) $url, '/', 1) === 0) ? (string) $url : PG_FUNCTIONS_DIR . '/' . $url);
        $root = realpath(PG_FUNCTIONS_DIR) . DIRECTORY_SEPARATOR;
        $path = (($path !== false) && is_file($path) && (strncmp($path, $root, strlen($root)) === 0)) ? $path : false;
    }

    $map = array();

    if ($path !== false) {
        // The bundled autoloader checks the same include gate as the API entry.
        if (!defined('PG_API_ENTRY')) {
            define('PG_API_ENTRY', true);
        }

        require_once($autoload);

        try {
            $font = \FontLib\Font::load($path);

            if ($font) {
                $font->parse();
                $map = (array) $font->getUnicodeCharMap();
                $font->close();
            }
        } catch (\Throwable $error) {
            // Not a font: the renderer does not draw with it.
            $map = array();
        }
    }

    if ($temporary !== '') {
        @unlink($temporary);
    }

    return $map;
}

/**
 * The part of a document a field belongs to, or '' for what the software
 * writes itself (captions, dates, figures). Pure.
 *
 * @param string $path  the field's place in the document's data: account.title
 * @return string
 */
function erp_pdf_letters_part($path)
{
    $parts = array(
        '/^account\.title$/' => 'account_name',
        '/^account\./' => 'account_address',
        '/^ship_to\./' => 'delivery_address',
        '/^lines\.\d+\.(description|product_code)$/' => 'lines',
        '/^movements\.\d+\.description$/' => 'movements',
        '/^(invoice|waybill|receipt)\.notes$/' => 'notes',
        '/^(invoice|waybill)\.(carrier_title|plate|driver_name)$/' => 'transport',
        '/^(invoice|waybill)\.(full_number|order_number|against_number|invoice_number|supplier_invoice_no|web_address)$/' => 'other',
        '/^(signature\.signer_name|receipt\.(full_number|payment_method)|documents\.\d+\.(number|their_number))$/' => 'other',
        '/^seller\./' => 'seller',
    );

    foreach ($parts as $pattern => $part) {
        if (preg_match($pattern, (string) $path)) {
            return $part;
        }
    }

    return '';
}

/**
 * What a document's PDF cannot draw, and where it stands. A letter only the
 * company's own details or the template hold is on every document alike and
 * nothing on this one can change it: the settings say it once
 * (erp_pdf_letters_own()) and it is not an answer here.
 *
 * @param string|false $html  the rendered document
 * @param callable     $data  returns the data it was rendered from; called
 *                            only when a letter is missing
 * @return array  empty, or letters (string[]) and parts (string[])
 */
function erp_pdf_letters($html, callable $data)
{
    if (!is_string($html) || !preg_match('/[^\x00-\x7F]|&#/', $html)) {
        return array();
    }

    $text = pg_pdf_document_text($html);
    $draws = pg_pdf_letters_template_draws($html);
    $missing = pg_pdf_missing_letters($text, $draws);

    // A currency's sign the font lacks is written as its code.
    if ($missing && class_exists('db', false) && isset(db::$con) && db::$con) {
        $text = pg_pdf_currency_signs($text, (array) db_items("SELECT code, symbol FROM currencies"));
        $missing = pg_pdf_missing_letters($text, $draws);
    }

    if (!$missing) {
        return array();
    }

    $found = array();
    $walk = function ($values, $path) use (&$walk, &$found, $text, $draws) {
        foreach ($values as $key => $value) {
            $here = ($path === '') ? (string) $key : ($path . '.' . $key);

            if (is_array($value)) {
                $walk($value, $here);
                continue;
            }

            $part = is_string($value) ? erp_pdf_letters_part($here) : '';

            if ($part === '') {
                continue;
            }

            // A field the template does not print has nothing to say.
            foreach (preg_split('/\s+/u', $value) ?: array() as $word) {
                $letters = pg_pdf_missing_letters($word, $draws);

                if ($letters && (strpos($text, $word) !== false)) {
                    $found[$part] = array_merge($found[$part] ?? array(), $letters);
                }
            }
        }
    };
    $walk((array) $data(), '');

    if (!array_diff(array_keys($found), array('seller'))) {
        return array();
    }

    $order = array('account_name', 'account_address', 'delivery_address', 'lines', 'movements', 'notes', 'transport', 'other', 'seller');

    return array(
        'letters' => array_values(array_intersect($missing, array_merge(...array_values($found)))),
        'parts' => array_values(array_intersect($order, array_keys($found))),
    );
}

/**
 * The letters every document would miss: those of the company's own details
 * and of the templates' words. Pure but for a font a template brings.
 *
 * @param string[] $texts      the company's details and the captions
 * @param string[] $templates
 * @return string[]
 */
function erp_pdf_letters_own(array $texts, array $templates)
{
    $missing = array();

    foreach ($templates as $template) {
        $words = implode("\n", $texts) . "\n" . pg_pdf_document_text((string) $template);
        $missing = array_merge($missing, pg_pdf_missing_letters($words, pg_pdf_letters_template_draws((string) $template)));
    }

    return array_values(array_unique($missing));
}

/**
 * erp_pdf_letters() of a stored document, read as it would be drawn now.
 *
 * @param string       $type     invoice | waybill | quote | purchase_order | receipt | reconciliation
 * @param int          $id       the document, the account for a reconciliation letter
 * @param array        $options  the letter's options
 * @param string|false $html     the rendering, when the caller has it already
 * @return array
 */
function erp_pdf_letters_of($type, $id, $options = array(), $html = null)
{
    $id = (int) $id;

    if ($type === 'invoice') {
        return erp_pdf_letters($html ?? erp_invoice_html($id), function () use ($id) {
            return erp_invoice_document_data($id);
        });
    }

    if ($type === 'waybill') {
        return erp_pdf_letters($html ?? erp_waybill_html($id), function () use ($id) {
            return erp_waybill_document_data($id);
        });
    }

    if ($type === 'quote') {
        return erp_pdf_letters($html ?? erp_quote_html($id), function () use ($id) {
            return erp_invoice_document_data(0, erp_quote_document_source(erp_quote($id)));
        });
    }

    if ($type === 'receipt') {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_paper.php');
        $paper = erp_receipt_paper($id);

        return ($paper === null) ? array() : erp_receipt_paper_letters($paper);
    }

    if ($type === 'purchase_order') {
        return erp_pdf_letters($html ?? erp_purchase_order_html($id), function () use ($id) {
            return erp_invoice_document_data(0, erp_purchase_order_document_source(erp_purchase_order($id)));
        });
    }

    return erp_pdf_letters($html ?? erp_reconciliation_html($id, $options), function () use ($id, $options) {
        return erp_reconciliation_data($id, $options);
    });
}

/**
 * The one sentence said of such a document, on a screen, in the log and in
 * an answer of the API.
 *
 * @param array  $found  erp_pdf_letters(), not empty
 * @param string $name   the document's number or title
 * @return string  plain text
 */
function erp_pdf_letters_sentence(array $found, $name)
{
    $names = array(
        'account_name' => lang('the account\'s name'),
        'account_address' => lang('the account\'s address and details'),
        'delivery_address' => lang('the delivery address'),
        'lines' => lang('the lines'),
        'movements' => lang('the movements'),
        'notes' => lang('the notes'),
        'transport' => lang('the carrier\'s details'),
        'other' => lang('a number or a name on the document'),
        'seller' => lang('your company\'s own details'),
    );

    return lang(array(
        'string' => '{var:1}: the PDF shows empty boxes in place of letters its font does not have. They are in: {var:2}.',
        'vars' => array((string) $name, implode(', ', array_intersect_key($names, array_flip($found['parts'])))),
    ));
}

/**
 * The notice on a document's screen, in front of its PDF and its e-mail:
 * what the PDF cannot draw, where it stands, and the browser's print.
 *
 * @param array  $found
 * @param string $name
 * @param string $url    the document's PDF address, with its query
 * @param string $class
 * @return string  HTML, empty when there is nothing to say
 */
function erp_pdf_letters_notice(array $found, $name, $url, $class = '')
{
    if (!$found) {
        return '';
    }

    $letters = implode(' ', array_slice($found['letters'], 0, 8)) . ((count($found['letters']) > 8) ? ' …' : '');

    return '<div class="alert theme-warning d-flex align-items-start gap-3' . (($class !== '') ? ' ' . h($class) : '') . '" role="note">'
        . '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 min-w-0"><p class="mb-1">' . h(erp_pdf_letters_sentence($found, $name)) . ' '
        . lang('Print it from the browser instead: the browser draws them with the computer\'s fonts and can save a PDF too.') . '</p>'
        . '<p class="small mb-3">' . lang('Missing letters') . ': <bdi>' . h($letters) . '</bdi></p>'
        . '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url . '&html=1&print=1') . '" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i>' . lang('Print') . '</a></div></div>';
}

/**
 * The line under a send form's attachment, for a reader the toolbar's E-mail
 * button took past the notice above.
 *
 * @param array  $found
 * @param string $url
 * @return string  HTML, empty when there is nothing to say
 */
function erp_pdf_letters_send_note(array $found, $url)
{
    if (!$found) {
        return '';
    }

    return '<div class="form-text fg-warning"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> '
        . lang('The recipient will see empty boxes in place of some letters in this PDF.')
        . ' <a href="' . h($url . '&html=1&print=1') . '" target="_blank" rel="noopener">' . lang('Print') . '</a></div>';
}

/**
 * The notice in the settings for what every document would miss: the
 * company's own details, the captions in the site's language and the words
 * written into a template.
 *
 * @return string  HTML, empty when there is nothing to say
 */
function erp_pdf_letters_settings_notice()
{
    $texts = array_values(erp_invoice_document_labels());

    foreach (array('ORGANIZATION_NAME', 'ORGANIZATION_ADDRESS_1', 'ORGANIZATION_ADDRESS_2', 'ORGANIZATION_CITY', 'ORGANIZATION_STATE', 'ORGANIZATION_COUNTRY', 'ERP_SELLER_TAX_OFFICE') as $name) {
        $texts[] = defined($name) ? (string) constant($name) : '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');
    $texts[] = pg_organization_phone();

    $letters = erp_pdf_letters_own($texts, array_column(erp_settings_documents(), 'current'));

    if (!$letters) {
        return '';
    }

    return '<div class="alert theme-warning d-flex align-items-start gap-3" role="note"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 min-w-0">' . h(lang(array(
            'string' => 'Every PDF document shows empty boxes in place of letters its font does not have: {var:1}. They are in your company\'s details, the captions or a template. Write them in other letters too, or print the documents from the browser. A single document does not say this again.',
            'vars' => implode(' ', array_slice($letters, 0, 12)) . ((count($letters) > 12) ? ' …' : ''),
        ))) . '</div></div>';
}

/**
 * The log line of a PDF nobody looked at before it was made: the copy kept
 * when a document is issued, which an automatic e-mail carries too.
 *
 * @param string $type
 * @param int    $id
 * @param string $name  the document's number
 * @param string $html  the rendering the PDF was made from
 */
function erp_pdf_letters_log($type, $id, $name, $html)
{
    // The log is read in the panel's language; a visitor's request may have
    // issued the document.
    $line = pg_staff_lang(function () use ($type, $id, $name, $html) {
        $found = erp_pdf_letters_of($type, $id, array(), $html);

        return $found ? erp_pdf_letters_sentence($found, $name) : '';
    });

    if ($line !== '') {
        log_activity($line);
    }
}

/**
 * The same sentence among the warnings of the API's answer that hands the
 * PDF out or sends it.
 *
 * @param string $type
 * @param int    $id
 * @param string $name
 * @param array  $options
 * @param string|null $html  the rendering, when the caller has it already
 */
function erp_pdf_letters_api_warn($type, $id, $name, $options = array(), $html = null)
{
    $found = erp_pdf_letters_of($type, $id, $options, $html);

    if ($found) {
        api_answer_warnings(array(erp_pdf_letters_sentence($found, $name)));
    }
}

/**
 * A paper marked to be read from right to left (pg_pdf_rtl_mirror_attr()) as
 * the browser lays it out so: the PDF turns the finished page round, here the
 * page's direction and the sides its stylesheet names are turned. Pure.
 *
 * @param string $html
 * @return string
 */
function erp_document_mirrored_page($html)
{
    if (!preg_match('/<html\b[^>]*\sdata-pg-mirror\b/i', (string) $html)) {
        return (string) $html;
    }

    $html = preg_replace('/<html\b/i', '$0 dir="rtl"', (string) $html, 1);

    return preg_replace_callback('~<style\b.*?</style>~is', function ($style) {
        $css = preg_replace_callback('/\b(text-align:\s*|(?:margin|padding|border)-)(left|right)\b/', function ($side) {
            return $side[1] . (($side[2] === 'left') ? 'right' : 'left');
        }, $style[0]);

        return preg_replace('/\b((?:margin|padding):\s*)([^\s;}]+) ([^\s;}]+) ([^\s;}]+) ([^\s;}]+)/', '$1$2 $5 $4 $3', $css)
            // A line keeps the order of its own letters, on the side it is read from.
            . '<style>body { text-align: right; } div, p, td, th, caption { unicode-bidi: plaintext; }</style>';
    }, $html);
}

/**
 * A document's HTML with the browser's print opened over it. Pure.
 *
 * @param string $html
 * @return string
 */
function erp_document_print_page($html)
{
    $html = erp_document_mirrored_page($html);
    $script = "<script>window.addEventListener('load', function () { window.print(); });</script>";
    $end = strripos((string) $html, '</body>');

    return ($end === false) ? ($html . $script) : (substr($html, 0, $end) . $script . substr($html, $end));
}
