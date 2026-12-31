<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the help of Site Settings > Assistants and agents: one line
 * for each of Pinegrap AI, Workspace agents, MCP servers, Voice and Canvas
 * templates and a Site keeper not set up yet, with "How does this work?" opening a drawer of numbered steps
 * that holds what more there is to say. Claude's row has its own set-up
 * drawer (includes/workspace/claude.php). The lines and steps are pure but
 * for lang(); the drawers are drawn by includes/settings/workspace_assistants.php.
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
 * The parts with a help line and a guide, in the rows' order. A key is its
 * card's id without pgset-.
 *
 * @return string[]
 */
function ws_assistants_help_keys()
{
    return array('ws-ai', 'ws-agents', 'ws-mcp', 'ws-voice', 'ws-canvas-templates', 'ws-keeper');
}

/**
 * A part's one line of help: what the person gets, in plain words.
 *
 * @param string $key one of ws_assistants_help_keys()
 * @return string '' for another part
 */
function ws_assistants_help_line($key)
{
    switch ($key) {
        case 'ws-ai':
            return lang('Write @ai in a channel and Pinegrap AI answers there, through your Pinegrap Premium licence.');
        case 'ws-agents':
            return lang('An agent answers in the channels it is added to when someone writes its @handle.');
        case 'ws-mcp':
            return lang('Connect another service\'s tools under an alias, then ask in a channel: "@github which pull requests wait for a review?"');
        case 'ws-voice':
            return lang('Voice messages in the channels are written out as text, so they can be read and searched.');
        case 'ws-canvas-templates':
            return lang('An agent makes a new canvas from a template, filling its named layers with words and pictures.');
        case 'ws-keeper':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');

            return ws_site_keeper_sentence();
    }

    return '';
}

/**
 * The title of a part's guide drawer.
 *
 * @param string $key one of ws_assistants_help_keys()
 * @return string
 */
function ws_assistants_guide_title($key)
{
    switch ($key) {
        case 'ws-ai':
            return lang('How Pinegrap AI works');
        case 'ws-agents':
            return lang('How agents work');
        case 'ws-mcp':
            return lang('How MCP servers work');
        case 'ws-voice':
            return lang('How voice transcripts work');
        case 'ws-canvas-templates':
            return lang('How canvas templates work');
        case 'ws-keeper':
            return lang('How the Site keeper works');
    }

    return '';
}

/**
 * A part's guide as numbered steps. A step may lead to another screen:
 * link is array(href, icon, label), the href relative to the panel.
 *
 * @param string $key one of ws_assistants_help_keys()
 * @return array[] each title, text and optionally link; empty for another part
 */
function ws_assistants_guide_steps($key)
{
    $access = array('api_settings.php', 'bi-key', lang('Application Access'));

    switch ($key) {
        case 'ws-ai':
            return array(
                array(
                    'title' => lang('An application for Pinegrap AI'),
                    'text'  => lang('Press Create Pinegrap AI\'s key in its settings: it makes the application Pinegrap AI writes through, without a secret, so it cannot sign in anywhere. To use another one, make it in Application Access and choose it under Use another application.'),
                    'link'  => $access,
                ),
                array(
                    'title' => lang('The licence key'),
                    'text'  => lang('Enter the subscription key of your Pinegrap Premium licence under Site Settings › General › Software. It is checked against the site\'s address: a key that does not match or has expired does not work.'),
                    'link'  => array(function_exists('pg_settings_link') ? pg_settings_link('general', 'pgset-software') : 'settings.php', 'bi-gear', lang('Site Settings › General › Software')),
                ),
                array(
                    'title' => lang('Switch it on'),
                    'text'  => lang('What is written in a channel where Pinegrap AI is asked is sent to the model at ai.pinegrap.com. Public channels are open to it, private ones only when their manager allows it.')
                        . ' ' . lang('It reads with the rights of the person who asked, never more.'),
                ),
                array(
                    'title' => lang('Try it'),
                    'text'  => lang('Press Try at the foot of its settings, then write @ai in a channel. The eye on the request means Pinegrap AI has taken it; the answer comes under the request, usually within a minute.')
                        . ' ' . lang('Checks the licence and asks the model for a one-word answer; it may take up to a minute.'),
                ),
            );

        case 'ws-agents':
            return array(
                array(
                    'title' => lang('Choose its kind'),
                    'text'  => lang('An agent that works through an application reads and writes with the permissions of that application, changed in Application Access. One that runs on a model answers through the provider and model you choose.'),
                    'link'  => $access,
                ),
                array(
                    'title' => lang('Runs on a model'),
                    'text'  => lang('Press + Add and A model on your own key, choose the provider, connect its key in Connections and choose a model. The application it writes through is made with it.')
                        . ' ' . lang('Then run its test: once it passes, the assistant window opens for it too.'),
                ),
                array(
                    'title' => lang('Works through an application'),
                    'text'  => lang('Press + Add and An agent that connects from outside and give it a name and a handle. Its application and key are made there; the key is shown once.')
                        . ' ' . lang('An application agent waits on its queue or is knocked at an address: poll suits a session that stays open; push starts a new run on each knock.'),
                ),
                array(
                    'title' => lang('Add it to a channel'),
                    'text'  => lang('In each channel its manager adds it and chooses when it is woken and what it may do by itself.'),
                ),
            );

        case 'ws-mcp':
            $ask = lang('Written in a channel where Pinegrap AI may be asked, the alias is answered by Pinegrap AI with the server\'s tools.');

            if (function_exists('ws_mcp_agent_ready') && ws_mcp_agent_ready()) {
                $ask .= ' ' . lang('A server that is an agent itself can answer on its own, without Pinegrap AI: choose the tool that takes the messages under Tools and settings.');
            }

            return array(
                array(
                    'title' => lang('Add a server'),
                    'text'  => lang('Press + Add and An MCP server on the list Assistants and agents, and give its address. The ready-made connectors are added, with their sign-in, on their pages in Connections.'),
                    'link'  => array('connections.php', 'bi-plug', lang('Connections')),
                ),
                array(
                    'title' => lang('Turn its tools on'),
                    'text'  => lang('The tools that only read are turned on when the server\'s tools are first read; turn the others on under Tools and settings.'),
                ),
                array(
                    'title' => lang('Ask in a channel'),
                    'text'  => $ask,
                ),
                array(
                    'title' => lang('Your own account'),
                    'text'  => lang('On a server people sign in to (OAuth), everybody may connect their own account, and tools that write can be turned on too: each call waits under the answer until the person who asked approves it, and runs with their own account.'),
                    'link'  => array('workspace_mcp.php', 'bi-person-gear', lang('My MCP connections')),
                ),
            );

        case 'ws-voice':
            // OpenAI's key is kept on its connection (CX9b), not on the card.
            $openai = function_exists('pg_ai_connection_page_url') ? pg_ai_connection_page_url('openai') : '';

            if ($openai === '') {
                $openai = 'connections.php';
            }

            return array(
                array(
                    'title' => lang('Choose the service'),
                    'text'  => lang('Choose OpenAI and connect it in Connections, or Custom address with the address and key of any service that answers like OpenAI\'s /audio/transcriptions.')
                        . ' ' . lang('The site\'s own account at the service pays for the transcripts.'),
                    'link'  => array($openai, 'bi-plug', lang('Connections')),
                ),
                array(
                    'title' => lang('Switch it on'),
                    'text'  => lang(array(
                        'string' => 'The sound of a voice message is sent to the chosen service and its text is kept beside the message. Public channels are written out, private ones only when their manager allows it. Recordings longer than {var:1} minutes are not sent.',
                        'vars'   => (int) ((defined('WS_VOICE_MAX_SECONDS') ? WS_VOICE_MAX_SECONDS : 300) / 60),
                    )),
                ),
                array(
                    'title' => lang('Spoken answers'),
                    'text'  => lang(array(
                        'string' => 'The text of an assistant\'s answer to a voice message is sent to the speech service, and the sound made from it is kept beside the answer as a voice message. Answers longer than {var:1} characters are spoken up to the sentence that fits.',
                        'vars'   => defined('WS_VOICE_SPEECH_MAX_CHARS') ? WS_VOICE_SPEECH_MAX_CHARS : 1500,
                    )) . ' ' . lang('The words of a voice message you ask for in your own talk with an assistant go to it too, and nothing else of that talk: your own recordings stay on the site.'),
                ),
            );

        case 'ws-canvas-templates':
            return array(
                array(
                    'title' => lang('Make a template'),
                    'text'  => lang('Open a canvas from Files in the image editor and choose Save as template in the save menu.'),
                ),
                array(
                    'title' => lang('Name its layers'),
                    'text'  => lang('An agent fills the named layers with words and pictures; a template without named layers can only be copied.'),
                ),
                array(
                    'title' => lang('Take one off the list'),
                    'text'  => lang('Untick it here and save.'),
                ),
            );

        case 'ws-keeper':
            return array(
                array(
                    'title' => lang('Choose the assistant'),
                    'text'  => lang('It works while nobody is signed in, so it has to pass its test first.'),
                ),
                array(
                    'title' => lang('Give it duties'),
                    'text'  => lang('Pick ready duties or write your own. Say what it does and when. In the next step you see exactly what it may do; nothing starts before you allow it.'),
                ),
                array(
                    'title' => lang('Allow what it may do'),
                    'text'  => lang('Its duties, its permission, its reports and its notebook stand on its own screen, where you can change them, pause it or remove it.'),
                    'link'  => array('site_keeper.php', 'bi-house-check', lang('Set up the Site keeper')),
                ),
            );
    }

    return array();
}

/**
 * A part's line of help with the button that opens its guide drawer.
 *
 * @param string $key one of ws_assistants_help_keys()
 * @return string HTML; '' for another part
 */
function ws_assistants_help_html($key)
{
    $line = ws_assistants_help_line($key);

    if ($line === '') {
        return '';
    }

    return '<p class="pg-text-2 fg-secondary d-flex flex-wrap align-items-center gap-2">' . h($line)
        . ' ' . ws_assistants_help_button($key) . '</p>';
}

/**
 * The button "How does this work?" that opens a part's guide drawer, for a
 * row that puts its line of help under a field (Pinegrap AI, Voice).
 *
 * @param string $key one of ws_assistants_help_keys()
 * @return string HTML
 */
function ws_assistants_help_button($key)
{
    $id = 'pgset-' . $key . '-guide';

    return '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-toggle="drawer" data-bs-target="#' . h($id) . '" aria-controls="' . h($id) . '">' . h(lang('How does this work?')) . '</button>';
}

/**
 * A part's guide drawer: what is still missing at its top, then its steps
 * numbered, each with its link, in the same stepper as Claude's set-up
 * drawer (ws_claude_setup_drawer_html()).
 *
 * @param string   $key       one of ws_assistants_help_keys()
 * @param bool     $in_dialog drawn in the settings dialog
 * @param string[] $missing   what is still missing, as sentences (the row's
 *                            head names the first)
 * @return string HTML; '' for a part without a guide
 */
function ws_settings_assistants_guide_drawer($key, $in_dialog, $missing = array())
{
    $steps = ws_assistants_guide_steps($key);

    if (empty($steps)) {
        return '';
    }

    $items = '';

    foreach ($steps as $step) {
        $link = '';

        if (!empty($step['link'])) {
            $link = '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($step['link'][0]) . '"><i class="bi ' . h($step['link'][1]) . '" aria-hidden="true"></i>' . h($step['link'][2]) . '</a>';
        }

        $items .= '
                        <li class="stepper-item active ws-claude-step">
                            <div>
                                <div class="pg-field-label">' . h($step['title']) . '</div>
                                <div class="pg-text-2 fg-secondary' . (($link !== '') ? ' mb-3' : '') . '">' . h($step['text']) . '</div>
                                ' . $link . '
                            </div>
                        </li>';
    }

    $close = '<button type="button" class="pg-button pg-button-quiet pg-button-sm ms-auto" ' . ($in_dialog ? 'data-pgdrawer-close' : 'data-bs-dismiss="drawer"') . '>' . h(lang('Close')) . '</button>';

    $list = '';

    // Voice hands over the transcripts' and the speech's lists together: a
    // sentence both name (the database, cURL) stands once.
    foreach (array_unique(array_map('strval', (array) $missing)) as $sentence) {
        $list .= '<li>' . h($sentence) . '</li>';
    }

    $top = ($list !== '') ? '<h4 class="pg-group-label">' . h(lang('Still missing')) . '</h4><ul class="pg-text-2 mb-5 ws-claude-missing">' . $list . '</ul>' : '';

    return pg_settings_drawer('pgset-' . $key . '-guide', h(ws_assistants_guide_title($key)), $top . '<ol class="stepper pg-stepper-cards ws-claude-setup-steps mb-0">' . $items . '</ol>', $in_dialog, $close);
}
