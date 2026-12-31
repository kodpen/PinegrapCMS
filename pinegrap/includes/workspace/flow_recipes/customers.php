<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Customers" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
 * @param WsFlowRecipeParts $make
 * @return array[] WsFlowRecipeParts::recipe()
 */
function ws_flow_recipes_customers($make)
{
    return array(
        $make->recipe('welcome_contact', lang('Welcome, then get in touch'), 'bi-person-plus', array('event:customer.created'), array(
            // The bare word is the Dashboard's title in some languages.
            $make->mail(lang(array('string' => 'Welcome (a greeting)', 'if_known' => true)) ?? lang('Welcome'), array(lang('Hello {{customer}},'), lang('Thank you for your interest. We are glad to have you with us.'))),
            $make->wait(3),
            $make->task(lang('Get in touch with {{record_title}}'), 2),
        )),
        $make->recipe('hot_call', lang('Call a customer who shows interest'), 'bi-fire', array('event:customer.hot'), array(
            $make->task(lang('Call {{record_title}}'), 1, 'high'),
            $make->tell(lang('{{record}} is showing a lot of interest. Interest score: {{trigger.score}}')),
        ), lang('Starts when the contact\'s interest score reaches the limit set for hot contacts.')),
        // The stage is told by the nightly pass, once an order: a hot
        // contact's new visit (customer.returned) would write every day.
        $make->recipe('welcome_back', lang('Welcome a customer back'), 'bi-door-open', array('event:customer.rhythm_stage_changed'), array(
            $make->mail(lang('Good to have you back'), array(lang('Hello {{customer}},'),
                lang('It is good to see you again. Thank you for your new order.')), 'marketing'),
            $make->tell(lang('{{record}} ordered again after a long time.')),
        ), lang('Starts the night after a customer who had stopped ordering orders again. The e-mail goes only to a customer who agreed to marketing e-mail.'),
            array('only_when' => array(array('field' => 'trigger.stage', 'op' => 'eq', 'value' => 'won_back')))),
        // Credit for a refund or a referral has the shop's own e-mail, and
        // points are turned into credit by the customer.
        $make->recipe('credit_given', lang('Tell about store credit'), 'bi-wallet2', array('event:credit.issued'), array(
            $make->mail(lang('You have store credit'), array(lang('Hello {{customer}},'),
                lang('We have added {{trigger.amount_text}} to your account as store credit. It is used at checkout when you are signed in.'),
                lang('Last day to use it: {{trigger.last_day_text|none, it does not expire}}'))),
        ), lang('Only for credit your team gives by hand. If a campaign profile already writes about store credit, the customer gets two e-mails.'),
            array('only_when' => array(array('field' => 'trigger.kind', 'op' => 'eq', 'value' => 'manual')))),
        $make->recipe('credit_ending_mail', lang('Say that store credit ends soon'), 'bi-hourglass-bottom', array('event:credit.expiring'), array(
            $make->mail(lang('Your store credit ends soon'), array($make->greeting('credit_name'),
                lang(array('string' => 'You have {var:1} of store credit left. The last day to use it is {var:2}.', 'vars' => array('^^credit_left^^', '^^credit_last_day^^'))),
                lang('It is used at checkout when you are signed in.') . $make->when_filled(lang(array('string' => 'Your account: {var:1}', 'vars' => array('^^credit_account_url^^'))), "\n"))),
        ), lang('Goes out two weeks before the credit ends, unless it was spent.')),
        // The start box keeps how many days before the last day it starts.
        $make->recipe('access_ending', lang('Say that bought access ends soon'), 'bi-door-closed', array('event:access.ending'), array(
            $make->mail(lang('Your access ends soon'), array($make->greeting('access_name'),
                '[[' . lang(array('string' => 'The last day of your access to {var:1}:', 'vars' => array('^^access_product^^'))) . '||' . lang('The last day of your access:') . ']] ^^access_last_day^^'
                    . $make->when_filled(lang(array('string' => 'Buy it again to keep it: {var:1}', 'vars' => array('^^access_buy_url^^')))))),
        ), lang('Goes out seven days before the last day; the start box of the flow holds the days. Nothing goes to a customer who has bought it again.')),
        $make->recipe('course_done', lang('Congratulate on a finished course'), 'bi-mortarboard', array('event:course.completed'), array(
            $make->mail(lang('Congratulations on finishing {{trigger.name}}'), array(lang('Hello {{customer}},'),
                lang('You have completed the course {{trigger.name}}. Congratulations, and thank you for learning with us.'))),
            $make->tell(lang('{{record}} completed the course {{trigger.name}}.')),
        )),
        $make->recipe('affiliate_look', lang('Look at a partner application'), 'bi-person-badge', array('event:affiliate.applied'), array(
            $make->task(lang('Look at the affiliate application of {{record_title}}'), 2),
            $make->tell(lang('{{record}} applied to the affiliate program.')),
        ), lang('The applicant already gets the site\'s own e-mail that the application was received.')),
        // An empty box where consent is asked is kept as a refusal too
        // (pg_consent_log_change()), and the event does not say whether there
        // was a yes before it: those places are left out.
        $make->recipe('consent_withdrawn', lang('Check the lists after a refused consent'), 'bi-shield-x', array('event:customer.consent_changed'), array(
            $make->task(lang('{{record_title}} no longer wants our messages: check the lists'), 1),
        ), lang('For lists kept outside the site. The site\'s own campaigns leave the person out by themselves. A box left empty at a sign-up, a checkout or a form does not start it.'),
            array('only_when' => array(
                array('field' => 'trigger.consent_status', 'op' => 'eq', 'value' => 'refused'),
                array('field' => 'trigger.consent_source', 'op' => 'neq', 'value' => 'signup'),
                array('field' => 'trigger.consent_source', 'op' => 'neq', 'value' => 'checkout'),
                array('field' => 'trigger.consent_source', 'op' => 'neq', 'value' => 'form'),
            ))),
    );
}
