<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the step "Permission" does not list among what a duty of
 * the Site keeper leaves out. An assistant that finds no right to send e-mail
 * in the site's lists says so, though the keeper's report to the person is the
 * site's own mail and needs none: beside "How I tell you: By e-mail at once"
 * that line reads as if no news would come. The plan itself is not changed.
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
 * A duty as the step draws it: without the items that deny the report its
 * person gets by e-mail. A duty that cannot be done keeps its last reason.
 * Pure.
 *
 * @param array    $duty      ws_keeper_duty()
 * @param string[] $report_to the plan's addresses
 * @return array the duty
 */
function ws_keeper_left_out_shown($duty, $report_to)
{
    if (!$report_to || !$duty['cannot'] || !ws_keeper_mails_only_me($duty['text'])) {
        return $duty;
    }

    $left = array_values(array_filter($duty['cannot'], function ($item) use ($duty) {
        return !ws_keeper_denies_mail($item, $duty['report'] === 'at_once');
    }));

    return ($duty['can'] || $left || $duty['notes']) ? array('cannot' => $left) + $duty : $duty;
}

/**
 * A text in one spelling: small letters, one kind of apostrophe and space, and
 * every word for an e-mail as "email", with its Turkish ending apart. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_keeper_mail_spelled($text)
{
    $text = mb_strtolower(strtr((string) $text, array('İ' => 'i', '’' => '\'', '‘' => '\'', '‑' => '-', '–' => '-')));
    $text = (string) preg_replace('/(?<!\p{L})(?:correos? electrónicos?|courriers? électroniques?|courriels?|correos?|e[- ]?mails?|mails?)(?![\p{L}-])/u', 'email', $text);
    $text = (string) preg_replace('/(?<!\p{L})(?:e[- ]?posta|e[- ]?mail)(?:lar|ler)?(?:\'?(yla|la|le|yı|ı|i))?(?!\p{L})/u', 'email', $text);

    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/**
 * Do a duty's words ask for a mail to their writer, and for no word to anybody
 * else? Only then is "no right to send e-mail" about the report. In doubt no:
 * the item is then shown. Pure.
 *
 * @param string $text the duty's
 * @return bool
 */
function ws_keeper_mails_only_me($text)
{
    $text = ws_keeper_mail_spelled($text);
    $others = 'customer|client|buyer|subscriber|member|visitor|applicant|user|newsletter|repl(?:y|ies)|answer|respond|team|colleague|staff|everyone|everybody'
        . '|supplier|vendor|accountant|bookkeeper|partner|compan(?:y|ies)|courier|carrier|guest|patient|student|pupil|parent|whoever|whomever|people|some(?:one|body)|any(?:one|body)'
        . '|müşteri|alıcı|abone|üye|ziyaretçi|başvuran|kullanıcı|bülten|e-bülten|yanıt|cevap|ekib|ekip|herkes'
        // A single "kişi" is who a matter is handed over to; the dative and the plural are written to.
        . '|tedarikçi|satıcı|muhasebe|ortağ|ortak|şirket|firma|kurye|kargocu|misafir|konuk|hasta|öğrenci|veli|kişiye|kişiler|kim(?:e|i|se|ler)?(?!\p{L})|insanlar|biri(?:ne|si|leri)'
        . '|kunde|käufer|abonnent|mitglied|besucher|bewerber|benutzer|nutzer|antwort|beantwort|mitarbeiter|alle an'
        . '|lieferant|zulieferer|händler|buchhalt|steuerberater|firmen|unternehmen|kurier|spedition|zusteller|gast(?!\p{L})|gäste|schüler|eltern|leute|menschen|personen|jemand|irgendwe|jedem(?!\p{L})|we[rnm](?!\p{L})'
        . '|comprador|suscript|miembro|visitante|usuario|respond|respuest|conteste|boletín|equipo|todos'
        . '|proveedor|contable|contador|socio|empresa|compañía|mensajer|transportista|repartidor|huésped|invitad|paciente|alumn|estudiante|padres|madres|quien|gente|personas?(?!\p{L})|alguien|cualquiera'
        . '|achet|abonné|membre|visiteur|utilisateur|répon|équipe|collègue'
        . '|fournisseur|comptable|partenaire|associé|entreprise|société|coursier|transporteur|livreur|invité|hôtes?(?!\p{L})|élève|étudiant|quiconque|gens(?!\p{L})|personnes|quelqu\'un|n\'importe qui|(?:à|ceux|celui|celles?) qui';

    if ((strpos($text, '@') !== false) || preg_match('/(?<!\p{L})(?:' . $others . ')/u', $text)) {
        return false;
    }

    $told = array(
        '(?<!\p{L})me(?: know)?(?: (?:at once|immediately|right away|straight away))? (?:by|via|through|an) email(?!\p{L})',
        '(?<!\p{L})email me(?!\p{L})',
        '(?<!\p{L})bana(?: hemen| anında| derhal)? email(?: ile)?(?!\p{L})',
        // Turkish leaves "bana" out: then nothing but the telling may stand there.
        '(?:^|[.,;:!?]|(?<!\p{L})ve)\s*(?:hemen |anında |derhal )?email(?: ile)?(?: hemen| anında| derhal)? (?:haber ver|bildir)(?!\p{L})',
        '(?<!\p{L})mir(?: bitte)?(?: sofort| umgehend| gleich)? (?:per|eine) email(?!\p{L})',
        '(?<!\p{L})(?:avíse|avisa|infórme|infórma|escríbe|escríba|notifíque|notifíca|mánde|mánda|envíe|envía)me(?: de inmediato| inmediatamente| enseguida)? (?:por|un) email(?!\p{L})',
        '-moi(?: aussitôt| tout de suite| immédiatement)? (?:par|un) email(?!\p{L})',
    );
    $rest = (string) preg_replace('/' . implode('|', $told) . '/u', ' ', $text, -1, $found);

    return ($found > 0) && !preg_match('/email|e-?posta/u', $rest);
}

/**
 * Does an item say that no e-mail can be sent, and nothing else? Every word of
 * it has to be one of those such a sentence is made of, in one language: a
 * word more (a newsletter, customers, an attachment) may be a limit of its
 * own, and the item is shown. Pure.
 *
 * @param string $item    one of `cannot`
 * @param bool   $at_once the duty reports at once; else "not at once" is true
 * @return bool
 */
function ws_keeper_denies_mail($item, $at_once)
{
    $words = preg_split('/[^\p{L}\p{N}\']+/u', ws_keeper_mail_spelled($item), -1, PREG_SPLIT_NO_EMPTY);

    if (!in_array('email', $words, true)) {
        return false;
    }

    // A language: what denies, what says "at once", the other words.
    $languages = array(
        array('no|not|cannot|can\'t|doesn\'t|don\'t|isn\'t|without|lacks?', 'at|once|immediately',
            'i|it|the|a|an|any|this|there|is|are|has|have|does|do|can|allowed|rights?|permissions?|for|of|to|in|by|these|site\'s|lists|send|sending|sends|tell|notify|inform|you|email|so|because|and'),
        array('yok|yoktur|yetkim|yetkisi|bulunmuyor|bulunmadığı|bulunmadığından|olmadığı|olmadığından|gönderemez|gönderemem|gönderemiyor|gönderemiyorum|gönderilemez|gönderilemiyor|veremez|veremem|veremiyor|veremiyorum|bildiremez|bildiremem|yapamaz|yapamam|değil', 'hemen|anında',
            'email|gönderme|göndermek|gönderimi|göndermeye|hakkı|hakkım|izni|iznim|izin|yetki|için|ile|haber|size|sana|bu|sitenin|sitede|listelerde|listelerinde|bir|ve'),
        array('kein|keine|keinen|nicht|ohne', 'sofort|umgehend',
            'er|es|ich|sie|ihnen|gibt|hat|habe|ist|kann|darf|recht|rechte|berechtigung|erlaubnis|zu|zum|zur|von|für|das|die|der|den|dem|senden|versenden|verschicken|schicken|versand|per|email|in|diesen|listen|eine|und|bescheid|geben|sagen|daher|weil'),
        array('no|ningún|ninguna|sin', 'inmediato|inmediatamente|enseguida',
            'tiene|tengo|hay|puede|puedo|se|le|permiso|permisos|derecho|para|de|a|por|el|la|los|un|enviar|enviarle|envío|mandar|avisar|avisarle|email|en|estas|listas|y|porque'),
        array('pas|aucun|aucune|sans', 'aussitôt|immédiatement|tout|suite',
            'il|elle|je|n\'a|n\'ai|n\'y|ne|n\'est|a|le|la|les|l\'|droit|droits|autorisation|permission|peut|peux|d\'envoyer|envoyer|l\'envoi|d\'envoi|envoi|un|des|de|d\'email|d\'|par|vous|prévenir|email|dans|ces|listes|et|car'),
    );

    foreach ($languages as $one) {
        $denies = preg_grep('/^(?:' . $one[0] . ')$/u', $words);
        $other = preg_grep('/^(?:' . $one[0] . '|' . $one[2] . ($at_once ? '|' . $one[1] : '') . ')$/u', $words, PREG_GREP_INVERT);

        if ($denies && !$other) {
            // "to lists" is a mailing, "in these lists" the site's own.
            return !preg_match('/(?<!\p{L})(?:to|a) (?:\p{L}+ )?list/u', ws_keeper_mail_spelled($item));
        }
    }

    return false;
}
