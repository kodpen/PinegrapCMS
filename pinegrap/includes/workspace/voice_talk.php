<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a voice message in a person's own talk with an assistant. The
 * talk is private and keeps its recordings on the site; an assistant may
 * still send one there when the person's own message asks for it in so many
 * words. ws_voice_message_place() (voice.php) asks this file for a talk
 * alone, so no other request loads it.
 *
 * What goes to the speech service is the text to be spoken, nothing of the
 * talk and no recording of the person's. The sound stands on a card under
 * the answer (pg_assistant_cards.js), as a video or a canvas does: its own
 * line hangs under the question and is not drawn (ws_talk_design_line()).
 *
 * Memory: docs/memory/workspace/workspace-voice-own-talk.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most voice messages one answer carries. */
if (!defined('WS_VOICE_TALK_MAX')) {
    define('WS_VOICE_TALK_MAX', 4);
}

/* ---------------------------------------------------------------------------
   Asked for in so many words
   ------------------------------------------------------------------------ */

/**
 * How a voice message is asked for, by language: `thing` its names, `ask`
 * the words that ask for it in the same sentence, `as` the answer wanted in
 * its form ("as a voice message"), `not` what makes it no request (a
 * refusal, a question about voice messages, one the person sends). A name
 * stands as § in the last three. Pure.
 *
 * @return array[] language => thing, ask, as, not
 */
function ws_voice_asked_words()
{
    // The endings a Turkish verb asks with: gönder, gönderin, göndersene,
    // gönderir misin, gönderebilir misiniz, göndermeni istiyorum.
    $stems = '(?:gönder|gonder|yolla|at|kayde[td]|yap|hazırla|hazirla|bırak|birak|ilet|oluştur|olustur|ver|üret|uret|çek|cek|anlat|söyle|soyle|oku|özetle|ozetle|cevapla|yanıtla|yanitla|açıkla|acikla|paylaş|paylas|dönüştür|donustur|çevir|cevir|bildir)';
    $endings = '(?:y?[ıiuü]n(?:[ıiuü]z)?|s[ea]n[ea]|[ıiuüea]?r\s+m[ıiuü]s[ıiuü]n(?:[ıiuü]z)?|y?[ea]bil(?:ir)?\s+m[ıiuü]s[ıiuü]n(?:[ıiuü]z)?|m[ea]n[ıi](?:z[ıi])?\s+(?:isti|rica)\p{L}*|[ıiuü]ver)?';
    // Up to a few words between a refusal and what it refuses, never past
    // the word that starts another clause.
    $few = '(?:(?!(?:so|but|and|then|just|also|aber|und|sondern|pero|sino|mais|donc|et)\b)[\p{L}\']+\s+){0,6}';

    return array(
        'en' => array(
            'thing' => '(?:voice|audio|spoken|sound)[\s-]*(?:message|note|memo|reply|answer|recording|clip)s?|voice[\s-]?mails?',
            'ask'   => '\b(?:send|make|record|leave|give|create|prepare|post|drop|shoot|do|want|need|would\s+like|\'d\s+like|please)\b'
                . '|\b(?:can|could|may)\s+(?:i|we)\s+(?:get|have|hear)\s+(?:an?|one|it|this|that|the|your)\b',
            'as'    => '\b(?:as|in|by|via|with|into)\s+(?:an?\s+|one\s+|your\s+)?(?:\p{L}+\s+)?§',
            'not'   => '\b(?:don\'?t|do\s+not|never|not|no|without|stop|instead\s+of|rather\s+than)\s+' . $few . '§'
                . '|§\s+(?:is|are|was)\s*(?:not|n\'t|unnecessary)|§\s+isn\'t'
                . '|\bhow\s+(?:to|do|does|can|could|should|would)\b[^§,]*§|\bwhat\s+(?:is|are|does)\s+(?:an?\s+|the\s+)?§'
                . '|^\W*(?:why|where|who|did|does|is|are|was|were|has|have|had|when\s+(?:did|do|does|is|was))\b[^§,]*§'
                . '|\b(?:can|may|could|should)\s+(?:i|we|people|customers|they|he|she)\b(?!\s+(?:get|have|hear)\s+(?:an?|one|it|this|that|the|your)\b)[^§,]*§'
                . '|\b(?:i|we)\s+(?:(?:can|could|may|should|must|will)\s+|(?:want|need|would\s+like|\'d\s+like)\s+to\s+)(?:send|record|make|leave|post|give|create)\b[^§,]*§',
        ),
        'tr' => array(
            'thing' => 'sesli\s+(?:mesaj|not|ileti|yan[ıi]t|ceva[pb]|kay[ıi]t|kayd|anlat[ıi]m)\p{L}*|ses\s+(?:mesaj|kay[ıi]t|kayd|not)\p{L}*',
            'ask'   => '(?<!\p{L})' . $stems . $endings . '(?!\p{L})|(?<!\p{L})(?:l[üu]tfen|istiyorum|istiyoruz|isterim|isteriz|rica|olsun|alabilir\s+miyi[mz])(?!\p{L})',
            'as'    => '§\s+(?:olarak|şeklinde|seklinde|ile)\s*$',
            'not'   => '§[^§,]*?(?<!\p{L})' . $stems . 'm[ea](?:y[ıi]n(?:[ıi]z)?|sen|z|)(?!\p{L})'
                . '|§[^§,]*(?<!\p{L})(?:istemi\p{L}*|gerek\s+yok|gereksiz|olmas[ıi]n|de[ğg]il|yerine)(?!\p{L})'
                . '|§\s+(?:\p{L}+\s+)?(?:nas[ıi]l|neden|niye|ni[çc]in|nedir|ne\s+demek|nerede|var\s+m[ıi])(?!\p{L})'
                . '|§[^§,]*m[ea]k\s+isti',
        ),
        'de' => array(
            'thing' => 'sprach[\s-]?(?:nachricht|memo|notiz|aufnahme|mitteilung|antwort)(?:en|s)?|audio[\s-]?(?:nachricht|aufnahme|botschaft)(?:en)?',
            'ask'   => '\b(?:schick(?:e|st|en)?|send(?:e|est|en)|mach(?:e|st|en)?|nimm|erstell(?:e|st|en)?|hinterlass(?:e|en)?|gib|gibst|geben|möchte|hätte|will|brauche|wünsche|bitte)\b',
            'as'    => '\b(?:als|per|mit|in)\s+(?:eine[rn]?\s+)?(?:\p{L}+\s+)?§',
            'not'   => '\b(?:keine?|keinen|nicht|nie|niemals|ohne|statt|anstatt|anstelle)\s+' . $few . '§|§\s+(?:\p{L}+\s+)?nicht\b'
                . '|\bwie\s+(?:kann|schick|send|nehm|mach|funktionier|geh)\p{L}*[^§,]*§|\bwas\s+(?:ist|sind)\s+(?:eine\s+)?§|\b(?:kann|darf|soll)\s+(?:ich|man|wir)\b[^§,]*§'
                . '|\bich\b[^§,]*§\s+(?:\p{L}+\s+)?(?:schicken|senden|verschicken|aufnehmen|machen|hinterlassen)\b',
        ),
        'es' => array(
            'thing' => '(?:mensaje|nota|respuesta|grabaci[óo]n|memo)s?\s+(?:de\s+)?(?:voz|audio)|audiomensajes?|un\s+audio\b',
            'ask'   => '\b(?:m[áa]nd[ae](?:me|nos|le)?|mandar(?:me|nos)|env[íi][ae](?:me|nos|le)?|enviar(?:me|nos)|gr[áa]b[ae](?:me|nos)?|grabar(?:me|nos)|d[ée]ja(?:me|nos)|haz(?:me|nos)?|prep[áa]ra(?:me|nos)?|cr[ée]a(?:me|nos)?|dame|danos|quiero|quisiera|querr[íi]a|gustar[íi]a|necesito|por\s+favor)\b',
            'as'    => '\b(?:como|en|con|por)\s+(?:una?\s+)?(?:\p{L}+\s+)?§',
            'not'   => '\b(?:no|nunca|jam[áa]s|sin|ning[úu]n|ninguna|en\s+vez\s+de|en\s+lugar\s+de)\s+' . $few . '§|\bc[óo]mo\s+(?:se|puedo|podemos|env|mand|grab|hag)\p{L}*[^§,]*§|\bqu[ée]\s+(?:es|son)\s+(?:una?\s+)?§'
                . '|\b(?:quiero|quisiera|necesito|puedo|podemos|gustar[íi]a)\s+(?:enviar|mandar|grabar|hacer|crear|dejar)(?!me|nos)\b[^§,]*§',
        ),
        'fr' => array(
            'thing' => '(?:message|m[ée]mo|note|r[ée]ponse|enregistrement)s?\s+(?:vocale?s?|vocaux|audio)|un\s+vocal\b',
            'ask'   => '\b(?:envoie[sz]?|envoy(?:er|ez)|fais|faites|faire|enregistre[rz]?|laisse[rz]?|donne[rz]?|pr[ée]pare[rz]?|cr[ée]e[rz]?|veux|voudrais|aimerais|besoin|pla[iî]t|stp|svp)\b',
            'as'    => '\b(?:en|par|avec|comme|dans)\s+(?:une?\s+)?(?:\p{L}+\s+)?§',
            'not'   => '\b(?:pas|jamais|sans|aucune?|plut[ôo]t\s+que|au\s+lieu)\s+(?:d\'\s*|de\s+)?' . $few . '§|\bcomment\b[^§,]*§|\bqu\'est-ce\s+qu[^§,]*§'
                . '|\b(?:je|nous)\s+(?:veux|voudrais|peux|dois|souhaite|aimerais|voulons|pouvons)\s+(?:envoyer|enregistrer|laisser|faire|cr[ée]er)\b[^§,]*§|\b(?:puis-je|peut-on)\b[^§,]*§',
        ),
    );
}

/**
 * A person's message as its own words alone: without quoted lines, code,
 * record tags and addresses, and without what stands in quotation marks
 * unless that is only the thing's name. A sentence pasted from elsewhere asks
 * for nothing. Pure.
 *
 * @param string $body ws_messages.body
 * @return string lower case
 */
function ws_voice_asked_own_words($body)
{
    $text = str_replace(array('’', '‘', 'İ', '§'), array("'", "'", 'i', ' '), (string) $body);
    $text = mb_strtolower($text, 'UTF-8');
    $text = (string) preg_replace(array('/```.*?(?:```|\z)/su', '/`[^`\n]*`/u', '/^\s*>.*$/mu', '/<[@#][^>\n]*>/u', '#\bhttps?://\S+#u'), ' ', ws_talk_person_words($text));
    $things = implode('|', array_column(ws_voice_asked_words(), 'thing'));

    return (string) preg_replace_callback('/"([^"]*)"|“([^”]*)”|„([^“”]*)[“”]|«([^»]*)»/u', function ($match) use ($things) {
        $inside = trim((string) end($match));

        return preg_match('/^(?:' . $things . ')$/u', $inside) ? $inside : ' ';
    }, $text);
}

/**
 * Do these words ask for a voice message, in so many words? A sentence that
 * names one and asks for it, in any language the site speaks. Pure.
 *
 * @param string $body the person's message, as written
 * @return bool
 */
function ws_voice_asked_for($body)
{
    foreach (preg_split('/[.!?;…\r\n]+/u', ws_voice_asked_own_words($body)) ?: array() as $sentence) {
        foreach (ws_voice_asked_words() as $words) {
            $marked = (string) preg_replace('/(?<!\p{L})(?:' . $words['thing'] . ')(?!\p{L})/u', '§', $sentence);

            if ((strpos($marked, '§') !== false) && !preg_match('/' . $words['not'] . '/u', $marked)
                && preg_match('/' . $words['ask'] . '|' . $words['as'] . '/u', $marked)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Whether a request was asked by the talk's one person in that talk, from
 * any window that shows it (the Studio's tab too). A task's, a note's, a
 * flow's and an MCP server's request are none. Pure.
 *
 * @param array|null $channel ws_channel()
 * @param array|null $request ws_ai_requests
 * @return bool
 */
function ws_voice_talk_own($channel, $request)
{
    if (!ws_channel_is_assistant_talk($channel) || !is_array($request)) {
        return false;
    }

    foreach (array('task_id', 'note_id', 'assist_job_id', 'mcp_server_id') as $other) {
        if ((int) ($request[$other] ?? 0) > 0) {
            return false;
        }
    }

    $person = (int) ($channel['created_by'] ?? 0);

    return ($person > 0) && ((int) ($request['requested_by'] ?? 0) === $person) && ((int) ($request['channel_id'] ?? 0) === (int) $channel['id']);
}

/**
 * Whether a message is the one the person asked this request with and asks
 * for a voice message: its own words alone, never its file, the screen or
 * record it was asked on, or another line of the talk. Pure.
 *
 * @param array|null $message ws_message() of the request's message_id
 * @param array      $request ws_ai_requests
 * @return bool
 */
function ws_voice_talk_message_asks($message, $request)
{
    return is_array($message) && ((int) ($message['deleted_at'] ?? 0) === 0)
        && ((int) ($message['id'] ?? 0) === (int) ($request['message_id'] ?? -1))
        && ((int) ($message['channel_id'] ?? 0) === (int) ($request['channel_id'] ?? -1))
        && ((string) ($message['sender_kind'] ?? '') === 'user') && ((int) ($message['sender_id'] ?? 0) === (int) ($request['requested_by'] ?? -1))
        && ws_voice_asked_for((string) ($message['body'] ?? ''));
}

/* ---------------------------------------------------------------------------
   Sent into the talk
   ------------------------------------------------------------------------ */

/**
 * An assistant's voice message into the talk: under the person's line, with
 * the checks of ws_voice_message_check(), and named in the request's work
 * file for the card under the answer.
 *
 * @param array  $row     ws_ai_requests
 * @param array  $writer  ws_assistant_writer()
 * @param array  $channel the talk
 * @param string $text    what is said
 * @param array  $options app_id, voice
 * @return array ws_voice_message_send()
 */
function ws_voice_talk_send($row, $writer, $channel, $text, $options)
{
    if (count((array) (ws_talk_work_file((int) $row['id'])['voices'] ?? array())) >= WS_VOICE_TALK_MAX) {
        return array('ok' => false, 'code' => '', 'field' => 'text', 'message_id' => 0,
            'error' => lang(array('string' => 'An answer carries at most {var:1} voice messages.', 'vars' => WS_VOICE_TALK_MAX)));
    }

    $options = array('request' => $row, 'parent_id' => (int) $row['message_id']) + $options;
    $sent = ws_talk_answering($channel, function () use ($writer, $channel, $text, $options) {
        return ws_voice_message_send($writer, $channel, $text, $options);
    });

    if ($sent['ok']) {
        $id = (int) $sent['message_id'];

        ws_talk_work_file_change((int) $row['id'], function ($data) use ($id) {
            $data['voices'] = array_merge(array_values((array) ($data['voices'] ?? array())), array(array('message_id' => $id)));

            return $data;
        });
    }

    return $sent;
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

/**
 * The voice messages of the answers whose work files ws_talk_extras() has
 * read: one query for the messages still there, one for what they say.
 *
 * @param array $files answer id => ws_talk_work_file()
 * @return array answer id => card[]: message_id, name, url, text
 */
function ws_voice_talk_cards($files)
{
    $ids = array();

    foreach ((array) $files as $file) {
        $ids = array_merge($ids, array_map('intval', array_column((array) ($file['voices'] ?? array()), 'message_id')));
    }

    $ids = array_values(array_unique(array_filter($ids)));

    if (!$ids) {
        return array();
    }

    $rows = array();

    foreach ((array) db_items("SELECT m.id, m.file_id, f.name FROM ws_messages m INNER JOIN files f ON f.id = m.file_id
        WHERE m.id IN (" . implode(',', $ids) . ") AND m.deleted_at = 0") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    $said = ws_voice_panels_present(array_column($rows, 'file_id'));
    $out = array();

    foreach ((array) $files as $answer_id => $file) {
        foreach ((array) ($file['voices'] ?? array()) as $voice) {
            $row = $rows[(int) ($voice['message_id'] ?? 0)] ?? null;

            if ($row) {
                $out[(int) $answer_id][] = array(
                    'message_id' => (int) $row['id'],
                    'name'       => pg_row_own_name((string) $row['name'], (int) $row['file_id']),
                    'url'        => PATH . encode_url_path((string) $row['name']),
                    'text'       => (string) ($said[(int) $row['file_id']]['transcript'] ?? ''),
                );
            }
        }
    }

    return $out;
}
