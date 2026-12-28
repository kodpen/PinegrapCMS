<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the dates of a bank statement that are not written with separators:
 * 20260923, and the ones with a month's name in the languages the headings
 * are read in (23 Sep 2026, 23 Eylül 2026, Sept. 23, 2026). Asked by
 * erp_bank_date() (bank_import.php) only for a cell that may be one, so the
 * ERP's shared load does not carry the names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * A word as the word lists hold it: lower case, letters without their
 * marks, every other sign a space, one space at either end so that a whole
 * word is found with its spaces. Pure; needs no intl extension.
 *
 * @param string $text
 * @return string
 */
function erp_bank_heading_fold($text)
{
    // A mark of its own after its letter, as a file saved on a Mac may have it.
    $text = (string) preg_replace('/\p{Mn}+/u', '', pg_list_search_fold((string) $text));
    $text = strtr($text, array(
        'ş' => 's', 'ș' => 's', 'ś' => 's', 'š' => 's', 'ß' => 'ss', 'ç' => 'c', 'ć' => 'c', 'č' => 'c', 'ğ' => 'g',
        'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'o', 'ø' => 'o',
        'ü' => 'u', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ű' => 'u', 'ů' => 'u',
        'ä' => 'a', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'ą' => 'a', 'ă' => 'a', 'æ' => 'ae',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'ě' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n', 'ń' => 'n', 'ň' => 'n', 'ł' => 'l', 'ľ' => 'l', 'ř' => 'r', 'ť' => 't', 'ț' => 't', 'ţ' => 't', 'ď' => 'd', 'đ' => 'd',
        'ź' => 'z', 'ż' => 'z', 'ž' => 'z', 'ý' => 'y', 'œ' => 'oe',
        'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ', 'й' => 'и', 'ё' => 'е',
    ));

    return ' ' . trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text)) . ' ';
}

/**
 * The names of the months, long and short, folded (erp_bank_heading_fold()).
 *
 * English, Turkish, German, French, Spanish, Italian, Portuguese, Dutch,
 * Polish, Swedish, Danish, Norwegian, Czech, Slovak, Hungarian, Romanian,
 * Finnish, Russian and Greek, and the case a date is written in where the
 * language has one. No name stands for two months: Croatian is left out,
 * whose "listopad" is October while it is November in Polish and Czech.
 *
 * @return array  name => 1-12
 */
function erp_bank_month_names()
{
    static $names = null;

    if ($names !== null) {
        return $names;
    }

    $months = array(
        1 => 'january|januar|januari|janner|jan|ocak|oca|janvier|janv|enero|ene|gennaio|gen|janeiro|styczen|stycznia|sty|leden|ledna|led|januara|ianuarie|ian|tammikuu|tammikuuta|tammi|январь|января|янв|ιανουαριοσ|ιανουαριου|ιαν',
        2 => 'february|februar|februari|feber|feb|subat|sub|fevrier|fevr|fev|febrero|febbraio|fevereiro|luty|lutego|lut|unor|unora|uno|februara|februarie|febr|helmikuu|helmikuuta|helmi|февраль|февраля|фев|февр|φεβρουαριοσ|φεβρουαριου|φεβ',
        3 => 'march|marz|maerz|mrz|mar|mart|mars|marzo|marco|maart|mrt|marzec|marca|marts|brezen|brezna|bre|marec|marcius|marc|martie|maaliskuu|maaliskuuta|maalis|март|марта|мар|μαρτιοσ|μαρτιου|μαρ',
        4 => 'april|apr|nisan|nis|avril|avr|abril|abr|aprile|kwiecien|kwietnia|kwi|duben|dubna|dub|aprila|aprilis|aprilie|huhtikuu|huhtikuuta|huhti|апрель|апреля|апр|απριλιοσ|απριλιου|απρ',
        5 => 'may|mai|mayis|mayo|maggio|mag|maio|mei|maj|maja|kveten|kvetna|kve|majus|toukokuu|toukokuuta|touko|маи|мая|μαιοσ|μαιου|μαι',
        6 => 'june|juni|jun|haziran|haz|juin|junio|giugno|giu|junho|czerwiec|czerwca|cze|cerven|cervna|cvn|juna|junius|iunie|iun|kesakuu|kesakuuta|kesa|июнь|июня|июн|ιουνιοσ|ιουνιου|ιουν',
        7 => 'july|juli|jul|temmuz|tem|juillet|juil|julio|luglio|lug|julho|lipiec|lipca|lip|cervenec|cervence|cvc|jula|julius|iulie|iul|heinakuu|heinakuuta|heina|июль|июля|июл|ιουλιοσ|ιουλιου|ιουλ',
        8 => 'august|aug|agustos|agu|aout|aou|agosto|ago|augustus|sierpien|sierpnia|sie|augusti|srpen|srpna|srp|augusta|augusztus|elokuu|elokuuta|elo|август|августа|авг|αυγουστοσ|αυγουστου|αυγ',
        9 => 'september|sept|sep|eylul|eyl|septembre|septiembre|setiembre|settembre|set|setembro|wrzesien|wrzesnia|wrz|zari|zar|septembra|szeptember|szept|septembrie|syyskuu|syyskuuta|syys|сентябрь|сентября|сен|сент|σεπτεμβριοσ|σεπτεμβριου|σεπ|σεπτ',
        10 => 'october|oct|oktober|okt|ekim|eki|octobre|octubre|ottobre|ott|outubro|out|pazdziernik|pazdziernika|paz|rijen|rijna|rij|oktobra|octombrie|lokakuu|lokakuuta|loka|октябрь|октября|окт|οκτωβριοσ|οκτωβριου|οκτ',
        11 => 'november|nov|kasim|kas|novembre|noviembre|novembro|listopad|listopada|lis|novembra|noiembrie|noi|marraskuu|marraskuuta|marras|ноябрь|ноября|ноя|нояб|νοεμβριοσ|νοεμβριου|νοε',
        12 => 'december|dec|dezember|dez|aralik|ara|decembre|diciembre|dic|dicembre|dezembro|grudzien|grudnia|gru|desember|des|prosinec|prosince|pro|decembra|decembrie|joulukuu|joulukuuta|joulu|декабрь|декабря|дек|δεκεμβριοσ|δεκεμβριου|δεκ',
    );
    $names = array();

    foreach ($months as $month => $list) {
        $names += array_fill_keys(explode('|', $list), $month);
    }

    return $names;
}

/**
 * A date written as 20260923, as 2026年9月23日 or with a month's name, and nothing after it
 * but a time: a text that only starts with one ("12 Mart 2026 rent") is a
 * description, and a long number that starts with one is a reference.
 *
 * A two-digit year stands last beside a month's name (23-Sep-26).
 *
 * @param string $text  trimmed
 * @return string  Y-m-d, or '' when it is not one
 */
function erp_bank_date_worded($text)
{
    $time = '(?:[T\s,]+\d{1,2}[:.]\d{2}[\d:.]*\s*(?:[ap]m|z|[+-]\d{2}:?\d{2})?)?$/iu';

    if (preg_match('/^((?:19|20)\d{2})(\d{2})(\d{2})' . $time, $text, $m) === 1) {
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[1] . '-' . $m[2] . '-' . $m[3] : '';
    }

    // 2026年9月23日 and 2026년 9월 23일: year, month and day by their signs.
    if (preg_match('/^((?:19|20)\d{2})\s*[年년]\s*(\d{1,2})\s*[月월]\s*(\d{1,2})\s*[日일]' . $time, $text, $m) === 1) {
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : '';
    }

    // The whole cell is short; a long text is spared the word lists.
    if ((strlen($text) > 80) || (preg_match('/\p{L}/u', $text) !== 1)) {
        return '';
    }

    $between = '[\s\-\/.,\']*';
    $name = '(\p{L}[\p{L}\p{Mn}]+)';

    // 23 Sep 2026, Sep 23 2026, 2026 Sep 23: which place holds what.
    $written = array(
        array('^(\d{1,2})(?:st|nd|rd|th|er|º)?' . $between . '(?:de\s+|d\')?' . $name . $between . '(?:(?:de|del)\s+)?(\d{4}|\d{2})\.?', 3, 2, 1),
        array('^' . $name . $between . '(\d{1,2})(?:st|nd|rd|th)?[\s\-\/.,\']+(\d{4}|\d{2})', 3, 1, 2),
        array('^(\d{4})' . $between . $name . $between . '(\d{1,2})\.?', 1, 2, 3),
    );
    $year = '';

    foreach ($written as $places) {
        $pattern = '/' . $places[0] . $time;

        if (preg_match($pattern, $text, $m) === 1) {
            $year = $m[$places[1]];
            $word = $m[$places[2]];
            $day = $m[$places[3]];
            break;
        }
    }

    if ($year === '') {
        return '';
    }

    $names = erp_bank_month_names();
    $month = $names[trim(erp_bank_heading_fold($word))] ?? 0;
    $year = (strlen($year) === 2) ? 2000 + (int) $year : (int) $year;

    return (($month > 0) && checkdate($month, (int) $day, $year) && erp_bank_year_fits($year)) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
}
