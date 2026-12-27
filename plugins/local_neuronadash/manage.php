<?php
/**
 * Neurona dashboard: create users, enrol / suspend and duplicate courses (managers only).
 */
require(__DIR__ . '/../../config.php');

use local_neuronadash\local\brand;
use local_neuronadash\local\manager;

require_login(null, false);
$context = context_system::instance();
require_capability('local/neuronadash:manage', $context);
if (!brand::enabled('enablemanage')) {
    redirect(new moodle_url('/local/neuronadash/index.php'));
}

$tab = optional_param('tab', 'create', PARAM_ALPHA);
if (!in_array($tab, ['create', 'enrol', 'duplicate'], true)) {
    $tab = 'create';
}
$q = optional_param('q', '', PARAM_TEXT);
$fcourse = optional_param('fcourse', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 20;

$url = new moodle_url('/local/neuronadash/manage.php', ['tab' => $tab]);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('manage', 'local_neuronadash'));
$PAGE->set_heading(get_string('manage', 'local_neuronadash'));
$PAGE->add_body_class('nvd-page');

$err = '';
$val = ['firstname' => '', 'lastname' => '', 'email' => '', 'username' => '', 'password' => '', 'idnumber' => '', 'doctype' => 'cedula',
    'forcechange' => 1, 'sendmail' => 1, 'courseid' => 0, 'roleid' => 0];
$dup = ['sourceid' => 0, 'fullname' => '', 'shortname' => '', 'categoryid' => 0, 'visible' => 0];
$listurl = new moodle_url($url, ['tab' => 'enrol', 'q' => $q, 'fcourse' => $fcourse, 'page' => $page]);

if (data_submitted() && confirm_sesskey()) {
    $act = required_param('act', PARAM_ALPHAEXT);
    try {
        if ($act === 'createuser') {
            $val = [
                'firstname' => required_param('firstname', PARAM_TEXT), 'lastname' => required_param('lastname', PARAM_TEXT),
                'email' => required_param('email', PARAM_RAW_TRIMMED), 'username' => optional_param('username', '', PARAM_RAW_TRIMMED),
                'idnumber' => optional_param('idnumber', '', PARAM_TEXT), 'doctype' => optional_param('doctype', 'cedula', PARAM_ALPHA),
                'password' => optional_param('password', '', PARAM_RAW), 'forcechange' => optional_param('forcechange', 0, PARAM_BOOL),
                'sendmail' => optional_param('sendmail', 0, PARAM_BOOL), 'courseid' => optional_param('courseid', 0, PARAM_INT),
                'roleid' => optional_param('roleid', 0, PARAM_INT),
            ];
            $r = manager::create_user($val);
            $a = (object) ['username' => s($r['username']), 'password' => s($r['password'])];
            $msg = get_string('created_ok', 'local_neuronadash', $a);
            if ($r['enrolled']) {
                $msg .= ' ' . get_string('created_enrolled', 'local_neuronadash');
            }
            if (!empty($val['sendmail'])) {
                $msg .= ' ' . get_string($r['mailed'] ? 'created_mailed' : 'created_notmailed', 'local_neuronadash');
            }
            redirect($url, $msg, null, \core\output\notification::NOTIFY_SUCCESS);
        } else if ($act === 'enroluser') {
            $uid = required_param('userid', PARAM_INT);
            $user = $DB->get_record('user', ['id' => $uid, 'deleted' => 0], '*', MUST_EXIST);
            $count = manager::enrol_student($uid, optional_param_array('courses', [], PARAM_INT));
            redirect($listurl, get_string('enrol_ok', 'local_neuronadash', (object) ($count + ['name' => s(fullname($user))])), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } else if ($act === 'status') {
            $suspend = optional_param('suspend', 0, PARAM_INT);
            $reactivate = optional_param('reactivate', 0, PARAM_INT);
            $short = manager::set_suspended($suspend ?: $reactivate, (bool) $suspend);
            redirect($listurl, get_string($suspend ? 'suspended_ok' : 'reactivated_ok', 'local_neuronadash', $short), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } else if ($act === 'requireid') {
            $on = (bool) required_param('on', PARAM_BOOL);
            \local_neuronadash\local\iddoc::set_required($on);
            redirect($listurl, get_string($on ? 'requireid_on' : 'requireid_off', 'local_neuronadash'), null,
                \core\output\notification::NOTIFY_SUCCESS);
        } else if ($act === 'duplicate') {
            $dup = [
                'sourceid' => required_param('sourceid', PARAM_INT), 'fullname' => required_param('fullname', PARAM_TEXT),
                'shortname' => required_param('shortname', PARAM_TEXT), 'categoryid' => required_param('categoryid', PARAM_INT),
                'visible' => optional_param('visible', 0, PARAM_BOOL),
            ];
            $new = manager::duplicate($dup['sourceid'], $dup['fullname'], $dup['shortname'], $dup['categoryid'], (bool) $dup['visible']);
            $link = html_writer::link(new moodle_url('/course/view.php', ['id' => $new->id]),
                get_string('opencourse', 'local_neuronadash'));
            redirect($url->out(false, ['tab' => 'duplicate']), get_string('duplicated_ok', 'local_neuronadash',
                (object) ['name' => s($new->shortname), 'link' => $link]), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    } catch (moodle_exception $e) {
        $err = $e->getMessage();
        if ($e->errorcode === 'nopermissions' || $e instanceof required_capability_exception) {
            throw $e;
        }
    }
}

$courses = manager::courses();
$roles = manager::roles();
$studentid = (int) array_key_first($roles);
$copts = function(int $selected, bool $blank, string $blanklabel = '') use ($courses) {
    $o = $blank ? [['id' => 0, 'name' => $blanklabel, 'selected' => !$selected]] : [];
    foreach ($courses as $id => $name) {
        $o[] = ['id' => $id, 'name' => $name, 'selected' => $id === $selected];
    }
    return $o;
};
$ropts = function(int $selected) use ($roles, $studentid) {
    $o = [];
    foreach ($roles as $id => $name) {
        $o[] = ['id' => $id, 'name' => $name, 'selected' => $id === ($selected ?: $studentid)];
    }
    return $o;
};

$data = [
    'tabs' => array_map(function($t) use ($tab, $url) {
        return ['name' => get_string('tab_' . $t, 'local_neuronadash'), 'url' => (new moodle_url($url, ['tab' => $t]))->out(false),
            'active' => $t === $tab];
    }, ['create', 'enrol', 'duplicate']),
    'extratabs' => \local_neuronadash\local\dashboard::certificates_link(),
    'backurl' => (new moodle_url('/local/neuronadash/index.php'))->out(false),
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'haserror' => $err !== '',
    'error' => $err,
    'create' => $tab === 'create', 'enrol' => $tab === 'enrol', 'duplicate' => $tab === 'duplicate',
    'idrequired' => \local_neuronadash\local\iddoc::required(),
    'v' => $val, 'docother' => $val['doctype'] === 'other',
    'forcechange' => !empty($val['forcechange']), 'sendmail' => !empty($val['sendmail']),
    'createcourses' => $copts((int) $val['courseid'], true, get_string('dontenrol', 'local_neuronadash')),
    'createroles' => $ropts((int) $val['roleid']),
];

if ($tab === 'enrol') {
    [$total, $rows] = manager::users($q, $fcourse, $page, $perpage);
    $data += [
        'q' => $q,
        'filtercourses' => $copts($fcourse, true, get_string('allcourses', 'local_neuronadash')),
        'targetcourses' => $copts(0, false),
        'fcourse' => $fcourse, 'page' => $page,
        'idmissing' => \local_neuronadash\local\iddoc::missing(),
        'users' => $rows, 'hasusers' => !empty($rows), 'total' => $total,
        'paging' => $OUTPUT->paging_bar($total, $page, $perpage, new moodle_url($url, ['q' => $q, 'fcourse' => $fcourse]), 'page'),
    ];
}
if ($tab === 'duplicate') {
    $cats = manager::categories();
    $catopts = [];
    foreach ($cats as $id => $name) {
        $catopts[] = ['id' => $id, 'name' => $name, 'selected' => $id === ($dup['categoryid'] ?: (int) array_key_first($cats))];
    }
    $data += [
        'dupcourses' => $copts((int) $dup['sourceid'], true, get_string('choosecourse', 'local_neuronadash')),
        'dupcategories' => $catopts,
        'd' => $dup, 'dupvisible' => !empty($dup['visible']),
    ];
}

$data += brand::context();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronadash/manage', $data);
echo $OUTPUT->footer();
