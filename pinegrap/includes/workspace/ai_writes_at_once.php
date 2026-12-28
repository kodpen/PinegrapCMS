<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI: a tool that writes at once (a note, a voice
 * message, a document, a drawing, the memory, a channel's message) and was
 * refused.
 *
 * The answer of the same turn waits (ws_ai_holds_answer()). What the model
 * says after it has read the refusal is its own: open words are left as they
 * are, and a claim of what no call has done gets one plain line.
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
 * Does a tool leave something behind: a proposal, or what it writes at once?
 * Every tool of an ability or of a flow's job does, but one that ends the
 * request, asks the person or, by its name's beginning, only reads; so a new
 * tool is one of them without being named. A name of neither list (an MCP
 * server's tool) is not known to write.
 *
 * @param string $name
 * @return bool
 */
function ws_ai_tool_writes($name)
{
    if (in_array($name, array('answer', 'fail', 'decide', 'ask_person', 'ask_to_watch_screen', 'console_read'), true)
        || preg_match('/^(?:read|find|list|search|look|view|load|match|check)_/', (string) $name)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

    return in_array($name, array_merge(array(), ...array_values(ws_assistant_abilities())), true) || isset(ws_assist_trial_tool_kinds()[$name]);
}

/**
 * What the tools that write at once do, in families: the calls, the line that
 * says it was not done, what is spoken of and the words that claim it, as
 * pieces of a pattern in English and in Turkish. A claim is a thing with a
 * word of ws_ai_write_done_words(), or one of the family's own words. A tool
 * without a family fails tests/workspace_ai_writes_at_once_test.php.
 *
 * @return array family => tools, line, thing, own
 */
function ws_ai_write_acts()
{
    return array(
        'drawing' => array(
            'tools' => array('draw_picture', 'draw_canvas', 'edit_canvas', 'change_canvas', 'draw_3d'),
            'line'  => lang('Nothing was drawn or changed in a drawing.'),
            'thing' => 'picture|drawing|image|canvas|illustration|resim|resm\pL*|görsel\pL*|çizim\pL*|tuval\pL*',
            'own'   => 'I\s+(?:have\s+)?(?:drew|drawn)|çizdim|çizildi|çiziliyor',
        ),
        'video' => array(
            'tools' => array('make_video'),
            'line'  => lang('No video was made.'),
            'thing' => 'videos?|clip|video\pL*',
            'own'   => '',
        ),
        'document' => array(
            'tools' => array('write_document'),
            'line'  => lang('No document was written.'),
            'thing' => 'documents?|report|belge\pL*|doküman\pL*|rapor\pL*',
            'own'   => '',
        ),
        'live_page' => array(
            'tools' => array('make_live_page', 'edit_live_page'),
            'line'  => lang('No live page was made or changed.'),
            'thing' => 'live\s+page|page|sayfa\pL*',
            'own'   => '',
        ),
        'voice' => array(
            'tools' => array('send_voice_message'),
            'line'  => lang('No voice message was sent.'),
            'thing' => 'voice|recording|audio|ses(?:i|li|im)?|kay[ıi]t|kayd\pL*',
            'own'   => 'seslendirdim',
        ),
        'note' => array(
            'tools' => array('add_task_note'),
            'line'  => lang('No note was added to the task.'),
            'thing' => 'notes?|not(?:u|unu|unuzu|um|umu|lar\pL*)?',
            'own'   => 'I\s+(?:have\s+)?noted|not\s+(?:ettim|aldım|düştüm|edildi)',
        ),
        'memory' => array(
            'tools' => array('remember', 'correct_memory', 'forget_memory'),
            'line'  => lang('Nothing was changed in the memory.'),
            'thing' => 'memory|hafıza\pL*|hafiza\pL*|belle[kğ]\pL*',
            'own'   => 'I\s*(?:[\'’]ll|\s+will|\s+have)\s+(?:remember|keep\s+(?:it|this|that)\s+in\s+mind|remembered|forgotten)|(?:remembered|forgotten)\s+(?:it|this|that)'
                . '|akl[ıi]mda\s+tut\pL*|hat[ıi]rlayaca[ğg][ıi]m|unuttum|unutaca[ğg][ıi]m|unutmayaca[ğg][ıi]m',
        ),
        'screen' => array(
            'tools' => array('fill_screen'),
            'line'  => lang('Nothing was written into the open screen.'),
            'thing' => 'forms?|fields?|screen|values?|form\pL*|alan\pL*|ekran\pL*|değer\pL*',
            'own'   => 'I\s+(?:have\s+)?filled|doldurdum|dolduruldu',
        ),
        'pin' => array(
            'tools' => array('pin_message'),
            'line'  => lang('No message was pinned.'),
            'thing' => '',
            'own'   => 'pinned|sabitledim|sabitlendi|iğneledim|iğnelendi',
        ),
        'unpin' => array(
            'tools' => array('unpin_message'),
            'line'  => lang('No message was unpinned.'),
            'thing' => 'pin|sabit\pL*|iğne\pL*',
            'own'   => 'unpinned',
        ),
        'react' => array(
            'tools' => array('react_message'),
            'line'  => lang('No emoji was put on a message.'),
            'thing' => 'emoji\pL*|reaction|ifade\pL*|tepki\pL*',
            'own'   => 'I\s+(?:have\s+)?reacted',
        ),
        'post' => array(
            'tools' => array('post_message'),
            'line'  => lang('No separate message was posted.'),
            'thing' => 'messages?|announcement|mesaj\pL*|duyuru\pL*',
            'own'   => 'I\s+(?:have\s+)?(?:posted|announced)|duyurdum|duyuruldu',
        ),
        'edit' => array(
            'tools' => array('edit_message'),
            'line'  => lang('No message was edited.'),
            'thing' => 'messages?|mesaj\pL*',
            'own'   => 'I\s+(?:have\s+)?(?:edited|corrected)|düzelttim|düzeltildi|düzenledim|düzenlendi',
        ),
        'delete' => array(
            'tools' => array('delete_message'),
            'line'  => lang('No message was deleted.'),
            'thing' => 'messages?|mesaj\pL*',
            'own'   => 'I\s+(?:have\s+)?(?:deleted|removed)|sildim|silindi|kaldırdım|kaldırıldı',
        ),
        'channel' => array(
            'tools' => array('set_channel_summary', 'set_channel_topic'),
            'line'  => lang('The summary and the topic of the channel were not changed.'),
            'thing' => 'summary|topic|özet\pL*|konu\pL*',
            'own'   => '',
        ),
        'question' => array(
            'tools' => array('ask_question'),
            'line'  => lang('No question was asked.'),
            'thing' => 'questions?|soru\pL*',
            'own'   => 'I\s+(?:have\s+)?asked|sordum|soruldu',
        ),
        'notebook' => array(
            'tools' => array('note_for_next_time', 'keeper_note', 'name_stuck_cause'),
            'line'  => lang('Nothing was noted for the next run.'),
            'thing' => 'notes?|notebook|cause|not(?:u|unu|um|umu|lar\pL*)?|defter\pL*|neden\pL*|sebe[pb]\pL*',
            'own'   => 'I\s+(?:have\s+)?noted|not\s+(?:ettim|aldım|düştüm|edildi)',
        ),
        'wake' => array(
            'tools' => array('set_wake'),
            'line'  => lang('No next run was set.'),
            'thing' => 'wake|run|uyan\pL*|çalışma\pL*',
            'own'   => '',
        ),
        'hand_over' => array(
            'tools' => array('hand_over'),
            'line'  => lang('Nothing was handed over to a person.'),
            'thing' => 'tasks?|görev\pL*',
            'own'   => 'handed\s+(?:it\s+)?over|devrettim|devredildi',
        ),
        'console' => array(
            'tools' => array('console_run'),
            'line'  => lang('Nothing was run in the Console.'),
            'thing' => 'console|command|konsol\pL*|komut\pL*',
            'own'   => 'I\s+(?:have\s+)?(?:ran|run)|çalıştırdım|çalıştırıldı',
        ),
    );
}

/**
 * The words that say a thing is done or on its way, as pieces of a pattern:
 * in Turkish the past of the first person and of the passive, but of reading
 * and looking.
 *
 * @return string
 */
function ws_ai_write_done_words()
{
    return 'sent|made|created|wrote|written|prepared|added|left|put|saved|stored|kept|posted|published|recorded|attached|generated|changed|updated|edited|corrected|deleted|removed|filled|entered|set|done|drew|drawn'
        . '|ready|below|here(?:[\'’]s|\s+is|\s+are)|(?:is|are)\s+being|on\s+(?:its|the)\s+way|comes?|coming|arrives?'
        . '|(?!(?:oku|bul|gör|incele|bak|ara|dene|iste|anla|kontrol)[dt])\pL+[dt][ıiuü]m|\pL+[ıiuü][ln]d[ıiuü]|\pL+(?:[aeou]n|[lr]en|l[ae]n)d[ıiu]|\pL+[aeıioöuü][ln][ıiuü]yor|haz[ıi]r|aşağıda\pL*|altında\pL*|ekte|işte|geliyor|gelecek|buyurun';
}

/**
 * Keeps on a request what became of a tool that writes at once: refused until
 * one call of it succeeds. Asked before a call is run (null) and after it.
 *
 * @param array      $state  by reference: writes
 * @param string     $name
 * @param array|null $result null while it has not run
 */
function ws_ai_write_seen(&$state, $name, $result)
{
    $done = ($result !== null) && !isset($result['error']) && !isset($result['rules']);

    if (!$done && !empty($state['writes'][$name])) {
        return;
    }

    foreach (ws_ai_write_acts() as $act) {
        if (in_array($name, $act['tools'], true)) {
            $state['writes'][$name] = $done ? 1 : 0;
        }
    }
}

/**
 * The lines for what an answer claims though every call of it was refused.
 * Read a clause at a time: a question, a condition and another's act claim
 * nothing, and a clause that says the thing was not done speaks for the whole
 * answer. Pure but for lang().
 *
 * @param string $text
 * @param array  $writes the state's writes, tool => 1 done, 0 refused
 * @return string '' when nothing false is claimed
 */
function ws_ai_write_claims($text, $writes)
{
    $lines = array();
    $text = str_replace(array('İ', '’'), array('i', '\''), (string) $text);
    $clauses = preg_split('/(?<=[.!?;:])\s+|\n+|,\s+|\s+(?:but|however|ama|ancak|fakat)\s+/iu', $text, -1, PREG_SPLIT_NO_EMPTY);
    // "not" is also the Turkish for a note.
    $not = '/(?<!\pL)(?:not(?!\s+(?:ekle|al[dıi]|et[ti]|edil|düş|bırak|yaz))|no|never|nothing|cannot|unable|failed|refused|without|değil|yok|hiçbir|başarısız|reddedildi|maalesef)(?!\pL)|n\'t(?!\pL)|\pL+m[ae]d[ıi]\pL*|\pL+m[ae]m[ıi]ş\pL*|\pL{2,}[ae]m[ıi]yor\pL*/iu';
    $open = '/\?|(?<!\pL)(?:if|can|could|would|should|shall|eğer|you(?:\'ve|\s+have)?\s+(?:sent|wrote|written|made|added|asked|attached|posted|left))(?!\pL)/iu';

    foreach (ws_ai_write_acts() as $act) {
        $seen = array_intersect_key((array) $writes, array_flip($act['tools']));

        if (!$seen || array_filter($seen)) {
            continue;
        }

        $thing = ($act['thing'] !== '') ? '/(?<!\pL)(?:' . $act['thing'] . ')(?!\pL)/iu' : '';
        $own = ($act['own'] !== '') ? '/(?<!\pL)(?:' . $act['own'] . ')(?!\pL)/iu' : '';
        $claimed = false;

        foreach ((array) $clauses as $clause) {
            $speaks = ($thing !== '') && preg_match($thing, $clause);

            if (preg_match($not, $clause)) {
                if ($speaks) {
                    $claimed = false;
                    break;
                }

                // "I will not forget it" is a promise to remember.
                if (!preg_match('/unutmayaca/iu', $clause)) {
                    continue;
                }
            }

            $claimed = $claimed || (!preg_match($open, $clause)
                && (($own !== '' && preg_match($own, $clause)) || ($speaks && preg_match('/(?<!\pL)(?:' . ws_ai_write_done_words() . ')(?!\pL)/iu', $clause))));
        }

        if ($claimed) {
            $lines[] = $act['line'];
        }
    }

    return implode("\n", $lines);
}

/**
 * An answer with the line for what it claims and no call has done. A job's
 * line opens its answer: a list keeps the first sentences alone
 * (ws_assist_two_sentences()).
 *
 * @param array  $row
 * @param array  $state writes
 * @param string $text
 * @return string
 */
function ws_ai_writes_worded($row, $state, $text)
{
    // The made-up site of a model's test judges the model's own words.
    $line = (empty($state['writes']) || ws_ai_test_site($row)) ? '' : ws_ai_write_claims($text, $state['writes']);

    if ($line === '') {
        return (string) $text;
    }

    return ((int) ($row['assist_job_id'] ?? 0) > 0) ? $line . "\n\n" . $text : ws_ai_new_worded($text, $line);
}
