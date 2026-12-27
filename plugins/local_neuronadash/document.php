<?php
/**
 * Asks the person for the identity document. Nothing else can be opened until it is given.
 */
require(__DIR__ . '/../../config.php');

use local_neuronadash\local\brand;
use local_neuronadash\local\iddoc;

require_login(null, false);
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/neuronadash/document.php'));
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('doc_title', 'local_neuronadash'));
$PAGE->set_heading(format_string($SITE->fullname));

$next = function() use ($SESSION) {
    $url = $SESSION->local_neuronadash_next ?? '';
    unset($SESSION->local_neuronadash_next);
    return new moodle_url($url !== '' ? $url : '/my/');
};
if (!iddoc::pending()) {
    redirect($next());
}

$err = '';
$type = optional_param('doctype', 'cedula', PARAM_ALPHA);
// Many sites use the identity card as the username: offer it already written.
$value = iddoc::valid_cedula($USER->username) ? $USER->username : '';
if (data_submitted() && confirm_sesskey()) {
    $value = required_param('docnumber', PARAM_TEXT);
    try {
        iddoc::save_own($type, $value);
        redirect($next(), get_string('doc_saved', 'local_neuronadash'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        $err = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronadash/document', [
    'action' => $PAGE->url->out(false), 'sesskey' => sesskey(), 'value' => $value, 'other' => $type === 'other',
    'haserror' => $err !== '', 'error' => $err, 'firstname' => $USER->firstname,
    'logouturl' => (new moodle_url('/login/logout.php', ['sesskey' => sesskey()]))->out(false),
] + brand::context());
echo $OUTPUT->footer();
