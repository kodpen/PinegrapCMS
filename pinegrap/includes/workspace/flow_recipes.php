<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the parts the ready setups (recipes) of Flows quick setup are
 * made of. The setups themselves stand in flow_recipes/, one file an area of
 * ws_flow_quick_areas(): flow_recipes/<area>.php holds one function,
 * ws_flow_recipes_<area>($make), that returns its list, and
 * ws_flow_quick_recipes() finds it by its name.
 *
 * A setup is data, in the shape the dialog sends: only boxes and starts that
 * exist. Its texts are written with lang() and nothing more: what a box
 * writes to somebody outside the shop is put into the site's own language by
 * ws_flow_site_worded() (flow_site_words.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(__DIR__ . '/flow_quick_assist.php');

/**
 * What a flow_recipes/<area>.php file builds its setups with. mail() and
 * sms() write to the person of the run's record; task() and tell() go to the
 * person who makes the flow until they choose others. A box without a part
 * of its own is written as array('kind' => …, 'config' => …), a condition or
 * a For each box with the steps it holds under steps. Pure.
 */
final class WsFlowRecipeParts
{
    /** The person's id. @var int */
    public $me;

    /** What a job preset needs to know: ws_flow_quick_assist_fill(). @var array|null */
    private $assist;

    /** The address of the shop's cart page, '' without one. @var string */
    public $cart_page;

    /** The day the setup is made, noon in UTC. @var DateTimeImmutable */
    private $day;

    /**
     * @param array $fill me; today (YYYY-MM-DD, today when not given);
     *                    assist (ws_flow_quick_assist_fill(), null for a
     *                    person who may not add the box); cart_page
     *                    (ws_flow_quick_cart_page())
     */
    public function __construct($fill)
    {
        $this->me = (int) ($fill['me'] ?? 0);
        $this->assist = $fill['assist'] ?? null;
        $this->cart_page = (string) ($fill['cart_page'] ?? '');

        // A start's date is a day of the site's calendar, counted on the
        // date alone, as the gallery's templates count it (ws_flow_templates()).
        $today = (string) ($fill['today'] ?? '');
        $today = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $today) === 1) ? $today : date('Y-m-d');
        $this->day = new DateTimeImmutable($today . ' 12:00:00', new DateTimeZone('UTC'));
    }

    /**
     * One ready setup.
     *
     * @param string   $key   its own among all setups: a-z, 0-9 and _
     * @param string   $title lang()
     * @param string   $icon  bi-…
     * @param string[] $fits  the starts it fits (event:<event> or a start
     *                        box's kind), the one to open on first; or
     *                        record, every start about a record (its texts
     *                        name it through {{record_title}})
     * @param array[]  $steps
     * @param string   $help  one line on when it writes, '' for none
     * @param array    $extra config (the start box's settings: daily(),
     *                        weekly(), monthly()), only_when (rows of field,
     *                        op, value; a value '' is asked before the steps)
     * @return array
     */
    public function recipe($key, $title, $icon, $fits, $steps, $help = '', $extra = array())
    {
        $lacks = '';

        // The dialog names an assistant's box by its setup's key: its
        // settings are the setup's (ws_flow_quick_assist_steps()).
        foreach ($steps as $at => $step) {
            if ($step['kind'] === 'assist') {
                $lacks = $step['lacks'];
                unset($steps[$at]['lacks']);
                $steps[$at]['preset'] = $key;
            }
        }

        return array('key' => $key, 'title' => $title, 'help' => $help, 'icon' => $icon, 'fits' => $fits, 'steps' => $steps, 'lacks' => $lacks,
            'config' => (array) ($extra['config'] ?? array()), 'only_when' => (array) ($extra['only_when'] ?? array()));
    }

    /**
     * An e-mail to the record's person.
     *
     * @param string          $subject
     * @param string|string[] $body    its paragraphs
     * @param string          $purpose info, or marketing: only to who agreed
     * @return array
     */
    public function mail($subject, $body, $purpose = 'info')
    {
        return array('kind' => 'email', 'config' => array('to' => '', 'recipient' => 'record_person', 'purpose' => $purpose, 'page_id' => 0,
            'subject' => $subject, 'body' => implode("\n\n", (array) $body)));
    }

    /**
     * The first line of an e-mail whose start may know no name: the contact's
     * ^^name^^ as the mail goes, or another field that holds the name.
     *
     * @param string $field
     * @return string
     */
    public function greeting($field = 'name')
    {
        return '[[' . lang(array('string' => 'Hello {var:1},', 'vars' => array('^^' . $field . '^^'))) . '||' . lang('Hello,') . ']]';
    }

    /**
     * A part of an e-mail that is left out while its one ^^field^^ is empty,
     * with the line breaks before it.
     *
     * @param string $text
     * @param string $before
     * @return string
     */
    public function when_filled($text, $before = "\n\n")
    {
        return '[[' . $before . $text . '||]]';
    }

    /**
     * An SMS to the record's person.
     *
     * @param string $text
     * @param string $purpose info or marketing
     * @return array
     */
    public function sms($text, $purpose = 'info')
    {
        return array('kind' => 'sms', 'config' => array('to' => '', 'recipient' => 'record_person', 'purpose' => $purpose, 'text' => $text));
    }

    /**
     * A task about the run's record.
     *
     * @param string $title
     * @param int    $due_in   days
     * @param string $priority low, normal, high or urgent
     * @param string $about    lines above the record, for what the record does
     *                         not say or a run without one
     * @return array
     */
    public function task($title, $due_in, $priority = 'normal', $about = '')
    {
        return array('kind' => 'task_open', 'config' => array('title' => $title, 'description' => (($about !== '') ? $about . "\n" : '') . '{{record}}' . "\n" . '{{record_link}}',
            'assignees' => array($this->me), 'due_in' => $due_in, 'priority' => $priority));
    }

    /**
     * "Tell me": a notice to the person who makes the flow.
     *
     * @param string $text
     * @return array
     */
    public function tell($text)
    {
        return array('kind' => 'notify', 'config' => array('user_ids' => array($this->me), 'text' => $text));
    }

    /**
     * "Complete with an assistant" with its job preset, one in a setup and
     * not inside another box. The dialog asks what it should do ($instruction
     * is what stands there first) and where it reports; the step after it
     * comes however the job ended. It proposes and never applies, no higher
     * than the site's highest level.
     *
     * A later step reads an earlier one's values by its place in the setup:
     * {{node.step1.summary}} for the first.
     *
     * @param string $instruction
     * @param array  $job proposes (the areas it proposes in, a key each of
     *                    ws_assist_area_rows(); every area when not given),
     *                    source (a list's records, one job when not given),
     *                    record (the kind of record it is about, for who
     *                    reads those only), closes_in (hours to decide)
     * @return array
     */
    public function assist($instruction, $job = array())
    {
        return ws_flow_quick_assist_box($this->assist, $instruction, $job);
    }

    /**
     * @param int $days
     * @return array
     */
    public function wait($days)
    {
        return array('kind' => 'delay', 'config' => array('mode' => 'for', 'amount' => $days, 'unit' => 'days'));
    }

    /**
     * A schedule start every day, from tomorrow.
     *
     * @param string $time HH:MM
     * @return array
     */
    public function daily($time)
    {
        return $this->schedule($this->day->modify('+1 day'), $time, 'daily');
    }

    /**
     * A schedule start every week, from the next such day after today.
     *
     * @param string $time    HH:MM
     * @param int    $weekday 1 Monday - 7 Sunday
     * @return array
     */
    public function weekly($time, $weekday = 1)
    {
        $ahead = ((int) $weekday - (int) $this->day->format('N') + 7) % 7;

        return $this->schedule($this->day->modify('+' . (($ahead > 0) ? $ahead : 7) . ' days'), $time, 'weekly', array((int) $weekday));
    }

    /**
     * A schedule start on the first of every month.
     *
     * @param string $time HH:MM
     * @return array
     */
    public function monthly($time)
    {
        return $this->schedule($this->day->modify('first day of next month'), $time, 'monthly');
    }

    private function schedule(DateTimeImmutable $date, $time, $repeat, $days = array())
    {
        return array('date' => $date->format('Y-m-d'), 'time' => $time, 'repeat' => $repeat, 'every' => 1, 'days' => $days, 'until' => '');
    }
}
