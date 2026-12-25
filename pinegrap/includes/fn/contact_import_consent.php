<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which columns of an imported contact file say whether somebody agreed to
 * commercial e-mail, and what they say together. A column asks for the
 * consent (Newsletter, E-Mail-Einwilligung) or for its opposite
 * (Unsubscribed, Keine Werbung). A contact is opted in only by a clear yes.
 *
 * Loaded by includes/fn/contact_import.php.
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
 * The words of those headings by language, as pg_contact_import_consent_key()
 * writes them. A heading is one of
 * - 'topics' or 'alone', by itself;
 * - 'before', any 'links' words, then a topic or a channel;
 * - a topic or a channel, then 'after'.
 * 'channels' say nothing by themselves (E-mail is the address). The *_topic
 * lists go with a topic only: "E-Mail-Anmeldung" may be the address somebody
 * signed up with. The no_* lists build the opposite in the same way, and
 * 'not' turns any heading of the language round.
 *
 * SMS, telephone and data protection are other consents. A date, a source or
 * a status of the consent is not the consent. None of them is here, so such a
 * heading stays unknown and the result names it.
 *
 * @return array language => list name => words
 */
function pg_contact_import_consent_words()
{
    static $words = null;

    if ($words !== null) {
        return $words;
    }

    // Used in every one of the languages.
    $topics = 'newsletter newsletters enewsletter emailnewsletter emailmarketing marketingemail marketingemails emailing ';
    $channels = 'email emails marketing ';

    $words = array(
        'en' => array(
            'topics' => $topics . 'promotionalemail promotionalemails commercialemails emailupdates emailoffers mailinglist',
            'channels' => $channels . 'marketingcommunications commercialmessages promotions advertising',
            'links' => 'to for the our into via by toreceive toreceiveour',
            'before' => 'optin optedin accepts accept receives receive wantstoreceive wouldliketoreceive agreesto agreedto agreestoreceive agreedtoreceive allows allow subscribed subscribe consent consents consented permission',
            'before_topic' => 'on wants signup signedup signedupfor subscription',
            'after' => 'optin optedin consent consents consented consentgiven permission permissions subscribed subscribe subscriber subscription allowed agreed',
            'after_topic' => 'accepted signup signedup',
            'alone' => 'optin optedin consent consented consentgiven subscribed marketingaccepted',
            'no_before' => 'unsubscribed unsubscribedfrom unsubscribedfromall optout optoutof optoutfrom optedout optedoutof optedoutofall hasoptedoutof donotsend donotreceive donotwant donotallow donotallowbulk dontsend doesnotwant doesnotaccept doesnotallow refuses refused declines declined',
            'no_after' => 'optout optedout unsubscribed refused declined notallowed',
            'no_alone' => 'unsubscribed optout optedout hasoptedout donotemail dontemail donotcontact',
            'not' => 'no not',
        ),
        'tr' => array(
            'topics' => $topics . 'bulten ebulten epostabulteni haberbulteni ticarielektronikileti ticariileti',
            'channels' => $channels . 'eposta mail ileti pazarlama epostapazarlama epostailepazarlama pazarlamaepostasi reklam kampanya tanitim etk iys',
            'after' => 'izni izin izinleri iznivar onayi onay aboneligi abonesi abone rizasi optin almakistiyor istiyor',
            'after_topic' => 'uyeligi uyesi kaydi abonelik kabul',
            'alone' => 'abone aboneoldu',
            'no_after' => 'istemiyor almakistemiyor reddi ret reddetti iptali izniyok onayiyok aboneligiiptal',
            'no_alone' => 'aboneliktencikti aboneliktencikmis aboneliktenayrildi bultendencikti epostagonderme epostagondermeyin',
        ),
        'de' => array(
            'topics' => $topics . 'emailwerbung werbemail werbemails werbeemail werbeemails werblicheemails werbung rundbrief',
            'channels' => $channels . 'mail mails werbe werbenachrichten newsletterversand newsletterempfang emailkontakt',
            'links' => 'in zu zum zur fur den die per',
            'before' => 'einwilligung zustimmung erlaubnis optin akzeptiert erlaubt',
            'before_topic' => 'abonniert abonnement mochte wunscht empfangt bekommt erhalt anmeldung angemeldet',
            'after' => 'einwilligung einwilligungen zustimmung erlaubnis genehmigung optin erlaubt zugestimmt erwunscht',
            'after_topic' => 'abo abonnement abonniert abonnieren abonnent anmeldung angemeldet gewunscht akzeptiert erhalten empfanger',
            'alone' => 'einwilligung eingewilligt zustimmung zugestimmt abonniert mochtenewslettererhalten',
            'no_before' => 'abgemeldet abmeldung abbestellt widerspruch optout',
            'no_after' => 'abgemeldet abmeldung abbestellt widerspruch widerrufen abgelehnt unerwunscht optout sperre',
            'no_alone' => 'abgemeldet abbestellt nichtkontaktieren',
            'not' => 'kein keine keinen nicht bittekeine',
        ),
        'fr' => array(
            'topics' => $topics . 'infolettre infolettres lettredinformation lettresdinformation bulletindinformation emailspromotionnels emailspublicitaires emailscommerciaux publicite',
            'channels' => $channels . 'courriel courriels communicationscommerciales communicationsmarketing offres offrescommerciales offrespromotionnelles prospectioncommerciale marketingparemail marketingparcourriel',
            'links' => 'a ala au aux la le les l de d dela des du par pour recevoir derecevoir',
            'before' => 'accepte jaccepte accord consentement autorisation abonne abonnee souhaite optin veut recevoir recoit',
            'before_topic' => 'abonnement inscription inscrit inscrite',
            'after' => 'consentement consenti autorise autorises autorisation abonne abonnee optin',
            'after_topic' => 'accepte acceptee acceptes abonnement inscription inscrit inscrite',
            'alone' => 'consentement abonne abonnee',
            'no_before' => 'desabonne desabonnee desabonnement desinscrit desinscrite desinscription refus refuse optout nepasrecevoir neplusrecevoir nesouhaitepas naccepte naccepteplus nepasenvoyer',
            'no_after' => 'desabonne desabonnee desinscrit desinscrite refuse refusee refuses optout',
            'no_alone' => 'desabonne desabonnee desinscrit desinscrite nepascontacter',
            'not' => 'pas pasde pasd non aucun aucune',
        ),
        'es' => array(
            'topics' => $topics . 'boletin boletines boletininformativo boletinesinformativos boletindenoticias comunicacionescomerciales correoscomerciales correospromocionales publicidad',
            'channels' => $channels . 'correo correos correoelectronico correoselectronicos marketingporcorreo marketingporcorreoelectronico marketingporemail ofertas promociones',
            'links' => 'a al ala el la los las de del para por en recibir pararecibir',
            'before' => 'acepta acepto aceptacion consentimiento consiente permiso permite autorizacion autoriza suscrito suscrita recibir recibe quiere desea optin',
            'before_topic' => 'suscripcion suscriptor',
            'after' => 'consentimiento suscrito suscrita autorizado autorizados permitido permitidos permiso optin',
            'after_topic' => 'aceptado aceptada aceptados aceptadas suscripcion',
            'alone' => 'consentimiento suscrito suscrita',
            'no_before' => 'baja dadodebaja dadadebaja rechaza rechazo optout',
            'no_after' => 'baja dadodebaja dadadebaja rechazado rechazada rechazados optout',
            'no_alone' => 'dadodebaja dadadebaja nocontactar noenviarcorreos noenviaremail noenviaremails',
            'not' => 'no sin',
        ),
        'it' => array(
            'topics' => $topics . 'emailpromozionali emailcommerciali comunicazionicommerciali comunicazionipromozionali pubblicita',
            'channels' => $channels . 'postaelettronica marketingviaemail offerte promozioni comunicazionimarketing',
            'links' => 'a al all alla alle il la le di del della delle per via allaricezionedi riceveredi ricevere aricevere',
            'before' => 'accetta accetto consenso autorizzazione autorizza acconsento acconsente riceve ricevere vuole desidera optin',
            'before_topic' => 'iscritto iscritta iscrizione abbonato abbonata',
            'after' => 'consenso autorizzato autorizzate optin',
            'after_topic' => 'accettato accettata accettate iscritto iscritta iscrizione',
            'alone' => 'consenso acconsento acconsente',
            'no_before' => 'disiscritto disiscritta disiscrizione rifiuta rifiuto optout',
            'no_after' => 'disiscritto disiscritta rifiutato rifiutata rifiutate optout',
            'no_alone' => 'disiscritto disiscritta noncontattare',
            'not' => 'no non nessun nessuna',
        ),
        'pt' => array(
            'topics' => $topics . 'boletim boletiminformativo boletinsinformativos emailspromocionais emailsdemarketing comunicacoescomerciais comunicacoesdemarketing publicidade',
            'channels' => $channels . 'correioeletronico correioelectronico marketingporemail ofertas promocoes',
            'links' => 'a ao as o os na no de da do para por receber areceber em',
            'before' => 'aceita aceito consentimento autorizacao autoriza permissao permite subscrito subscrita receber recebe deseja quer concorda concordaem optin',
            'before_topic' => 'inscrito inscrita inscricao assinante assina subscreveu subscricao',
            'after' => 'consentimento permitido permitidos permissao autorizado autorizados subscrito subscrita optin',
            'after_topic' => 'aceito aceita aceite inscrito inscrita inscricao assinante subscricao',
            'alone' => 'consentimento subscrito subscrita',
            'no_before' => 'descadastrado descadastrada desinscrito desinscrita recusa recusou optout',
            'no_after' => 'descadastrado descadastrada desinscrito desinscrita recusado recusada optout',
            'no_alone' => 'descadastrado descadastrada desinscrito desinscrita naocontatar naocontactar',
            'not' => 'nao sem',
        ),
        'nl' => array(
            'topics' => $topics . 'nieuwsbrief nieuwsbrieven reclamemail reclamemails reclameemails commercieleemail commercieleemails',
            'channels' => $channels . 'mail mails mailing mailings reclame aanbiedingen marketingviaemail',
            'links' => 'voor op de het van met via aan',
            'before' => 'toestemming akkoord geabonneerd abonnee accepteert optin',
            'before_topic' => 'aangemeld aanmelding ingeschreven inschrijving ontvangt wil wenst',
            'after' => 'toestemming akkoord geabonneerd toegestaan gewenst optin',
            'after_topic' => 'abonnee aangemeld aanmelding ingeschreven inschrijving ontvangen',
            'alone' => 'toestemming geabonneerd abonnee wilnieuwsbriefontvangen',
            'no_before' => 'uitgeschreven uitschrijving afgemeld afmelding weigert optout',
            'no_after' => 'uitgeschreven uitschrijving afgemeld afmelding geweigerd ongewenst optout',
            'no_alone' => 'uitgeschreven afgemeld nietmailen nietcontacteren',
            'not' => 'geen niet',
        ),
    );

    foreach ($words as $language => $lists) {
        foreach ($lists as $name => $list) {
            $words[$language][$name] = explode(' ', trim($list));
        }
    }

    return $words;
}

/**
 * A heading as the lists above write it: lower case, no accents, spaces or
 * signs. Pure.
 *
 * @param mixed $heading
 * @return string
 */
function pg_contact_import_consent_key($heading)
{
    // Letters pg_list_search_bare() keeps where PHP has no intl extension.
    $word = strtr(pg_list_search_bare(pg_list_search_fold((string) $heading)), array('ß' => 'ss', 'ã' => 'a', 'õ' => 'o', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'ï' => 'i'));

    return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $word);
}

/**
 * Whether a key is made of a first word, any links, and one of $ends;
 * or of one of $ends and a last word. Pure.
 *
 * @param string   $key
 * @param string[] $before
 * @param string[] $after
 * @param string[] $links
 * @param string[] $ends topics and channels
 * @return bool
 */
function pg_contact_import_consent_joined($key, array $before, array $after, array $links, array $ends)
{
    $linked = '/^(?:' . implode('|', $links) . ')+$/';

    foreach ($ends as $end) {
        if (strncmp($key, $end, strlen($end)) === 0) {
            if (in_array(substr($key, strlen($end)), $after, true)) {
                return true;
            }
        }

        if (substr($key, -strlen($end)) !== $end) {
            continue;
        }

        $first = substr($key, 0, -strlen($end));

        foreach ($before as $word) {
            if (($first === $word) || (($first !== '') && (strncmp($first, $word, strlen($word)) === 0) && preg_match($linked, substr($first, strlen($word))))) {
                return true;
            }
        }
    }

    return false;
}

/**
 * What a heading asks about commercial e-mail. Pure.
 *
 * @param mixed $heading
 * @return string 'asks' when a yes under it is a consent, 'refuses' when a
 *                yes under it is a refusal, '' when it is not about it
 */
function pg_contact_import_consent_heading($heading)
{
    $key = pg_contact_import_consent_key($heading);

    if ($key === '') {
        return '';
    }

    $keys = array($key);

    // "Newsletter (ja/nein)" is "Newsletter".
    if (preg_match('/^(.+?)(?:yesno|yn|truefalse|evethayir|eh|janein|jn|ouinon|sino|sn|simnao|janee|10)$/', $key, $match)) {
        $keys[] = $match[1];
    }

    $none = array_fill_keys(array('links', 'before', 'before_topic', 'after_topic', 'no_before', 'not'), array());

    foreach (pg_contact_import_consent_words() as $lists) {
        $lists += $none;
        $all = array_merge($lists['topics'], $lists['channels']);
        $asks = function ($key) use ($lists, $all) {
            return in_array($key, $lists['topics'], true)
                || in_array($key, $lists['alone'], true)
                || pg_contact_import_consent_joined($key, $lists['before'], $lists['after'], $lists['links'], $all)
                || pg_contact_import_consent_joined($key, $lists['before_topic'], $lists['after_topic'], $lists['links'], $lists['topics']);
        };

        foreach ($keys as $key) {
            if (in_array($key, $lists['no_alone'], true) || pg_contact_import_consent_joined($key, $lists['no_before'], $lists['no_after'], $lists['links'], $all)) {
                return 'refuses';
            }

            foreach ($lists['not'] as $not) {
                $rest = (strncmp($key, $not, strlen($not)) === 0) ? substr($key, strlen($not)) : '';

                if (($rest !== '') && ($asks($rest) || in_array($rest, $lists['channels'], true))) {
                    return 'refuses';
                }
            }

            if ($asks($key)) {
                return 'asks';
            }
        }
    }

    return '';
}

/**
 * The file's columns about commercial e-mail. Pure.
 *
 * @param array $columns      file column index => heading as written
 * @param array $column_names file column index => contacts column or false,
 *                            before repeated ones are left out
 * @return array array('asks' => indexes whose yes is a consent, 'refuses' =>
 *               indexes whose yes is a refusal)
 */
function pg_contact_import_consent_columns(array $columns, array $column_names)
{
    $refuses = array();

    foreach ($column_names as $key => $column) {
        if (($column === false) && (pg_contact_import_consent_heading($columns[$key] ?? '') === 'refuses')) {
            $refuses[] = $key;
        }
    }

    return array('asks' => array_keys($column_names, 'opt_in', true), 'refuses' => $refuses);
}

/**
 * What a cell says under a heading that asks the opposite. A status word of
 * the consent ("denied") would be a guess there; the heading's own words
 * again ("Unsubscribed") are not. Pure.
 *
 * @param mixed $cell
 * @return string 'refused', 'nothing' (empty, a dash or a no: somebody who
 *                did not unsubscribe has not agreed by that) or 'unclear'
 */
function pg_contact_import_refusal_cell($cell)
{
    $text = trim((string) pg_csv_formula_unguard(trim((string) $cell)));

    if (preg_match('/^[-–—]*$/u', $text)) {
        return 'nothing';
    }

    $answer = pg_opt_in_answer($text, true);

    if ($answer !== null) {
        return $answer ? 'refused' : 'nothing';
    }

    return (pg_contact_import_consent_heading($text) === 'refuses') ? 'refused' : 'unclear';
}

/**
 * The row's values with the one answer its consent columns give together, for
 * pg_contact_import_row_opt_in(): a no in any of them is a no, an unclear
 * word under an opposite heading opts nobody in, then one clear yes is a yes.
 * Without a column that asks, and without a refusal, there is no 'opt_in' and
 * the screen's switch decides. Pure.
 *
 * @param array $values  contacts column => value
 * @param array $row     the cells by file column
 * @param array $consent pg_contact_import_consent_columns()
 * @return array contacts column => value
 */
function pg_contact_import_consent_values(array $values, array $row, array $consent)
{
    $answers = array();
    $unclear = false;

    foreach ($consent['asks'] as $key) {
        $answers[] = pg_opt_in_answer($row[$key] ?? '');
    }

    foreach ($consent['refuses'] as $key) {
        $says = pg_contact_import_refusal_cell($row[$key] ?? '');
        $unclear = $unclear || ($says === 'unclear');

        if ($says === 'refused') {
            $answers[] = false;
        }
    }

    unset($values['opt_in']);

    if (in_array(false, $answers, true)) {
        $values['opt_in'] = '0';
    } elseif ($unclear) {
        $values['opt_in'] = '';
    } elseif ($consent['asks']) {
        $values['opt_in'] = in_array(true, $answers, true) ? '1' : '';
    }

    return $values;
}

/**
 * The cells of those columns that are neither yes nor no, but for the first
 * column that asks, whose cell pg_contact_import_value() names. Pure.
 *
 * @param array $row     the cells by file column
 * @param array $consent pg_contact_import_consent_columns()
 * @param array $columns file column index => heading as written
 * @return string[] sentences
 */
function pg_contact_import_consent_problems(array $row, array $consent, array $columns)
{
    $problems = array();

    foreach (array_slice($consent['asks'], 1) as $key) {
        $problems[] = pg_contact_import_value('opt_in', $row[$key] ?? '', 0, trim((string) $columns[$key]))['problem'];
    }

    foreach ($consent['refuses'] as $key) {
        if (pg_contact_import_refusal_cell($row[$key] ?? '') === 'unclear') {
            $problems[] = pg_contact_import_opt_in_problem(trim((string) $columns[$key]), trim((string) pg_csv_formula_unguard(trim((string) $row[$key]))));
        }
    }

    return array_values(array_filter($problems, 'strlen'));
}
