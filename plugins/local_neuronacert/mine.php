<?php
/**
 * Certificates of the student.
 */
require(__DIR__ . '/../../config.php');

use local_neuronacert\local\issuer;
use local_neuronadash\local\brand;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guestsarenotallowed');
}
$userid = optional_param('userid', 0, PARAM_INT) ?: $USER->id;
$syscontext = context_system::instance();
if ($userid != $USER->id) {
    require_capability('local/neuronacert:manage', $syscontext);
}
$user = core_user::get_user($userid, '*', MUST_EXIST);
$c = 'local_neuronacert';
$title = get_string($userid == $USER->id ? 'mycertificates' : 'certificates', $c);
$PAGE->set_context($syscontext);
$PAGE->set_url(new moodle_url('/local/neuronacert/mine.php', $userid != $USER->id ? ['userid' => $userid] : []));
$PAGE->set_pagelayout('report');
$PAGE->set_title($title);
$PAGE->set_heading($title);
$PAGE->add_body_class('nvd-page');

$items = [];
foreach (issuer::of_user($userid) as $r) {
    $v = json_decode((string) $r->data, true) ?: [];
    $items[] = [
        'course' => $v['curso'] ?? ($r->fullname !== null ? html_entity_decode(format_string($r->fullname), ENT_QUOTES, 'UTF-8') : ''),
        'official' => $r->kind === 'official', 'kind' => get_string('kind_' . $r->kind, $c),
        'hours' => $r->hours, 'hashours' => $r->hours > 0, 'date' => issuer::longdate((int) $r->timecreated),
        'code' => $r->number ?: $r->code, 'url' => issuer::file_url($r->id), 'download' => issuer::file_url($r->id, 'pdf', true),
        'verify' => $r->kind === 'own' ? issuer::verify_url($r->code) : '', 'canverify' => $r->kind === 'own',
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronacert/mine', ['items' => $items, 'hasitems' => !empty($items),
    'title' => $title, 'fullname' => fullname($user)] + brand::context());
echo $OUTPUT->footer();
