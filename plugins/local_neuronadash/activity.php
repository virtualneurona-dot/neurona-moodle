<?php
/**
 * Detailed activity of one user (what they did, where and when), with export.
 * Also exports the activity of all users/students of the platform (managers only).
 */
require(__DIR__ . '/../../config.php');

use local_neuronadash\local\activity;
use local_neuronadash\local\brand;
use local_neuronadash\local\dashboard;
use local_neuronadash\local\data;
use local_neuronadash\local\geo;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guestsarenotallowed');
}

$userid = optional_param('userid', 0, PARAM_INT);
$courseid = optional_param('course', 0, PARAM_INT);
$period = optional_param('period', 30, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);
$all = optional_param('all', 0, PARAM_BOOL);
$onlystudents = optional_param('students', 1, PARAM_BOOL);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
$period = dashboard::valid_period($period, 30);
$since = dashboard::period_since($period);
$c = 'local_neuronadash';

$syscontext = context_system::instance();
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('nvd-page');
$dash = new dashboard($USER);

$columns = [
    'date' => get_string('col_date', $c),
    'time' => get_string('col_time', $c),
    'course' => get_string('course'),
    'type' => get_string('col_type', $c),
    'activity' => get_string('col_activity', $c),
    'action' => get_string('col_action', $c),
    'ip' => get_string('col_ip', $c),
    'location' => get_string('col_location', $c),
];
$torow = function(stdClass $log) {
    $d = activity::describe($log);
    return [
        'date' => userdate($log->timecreated, get_string('strftimedatefullshort', 'langconfig')),
        'time' => userdate($log->timecreated, get_string('strftimetime', 'langconfig')),
        'course' => $d['course'],
        'type' => $d['type'],
        'activity' => $d['activity'],
        'action' => $d['verb'],
        'ip' => $log->ip,
        'location' => geo::locate($log->ip),
    ];
};

// ---------------------------------------------------------------------------------------------
// Export of everyone's activity (platform managers only).
// ---------------------------------------------------------------------------------------------
if ($all) {
    require_capability('local/neuronadash:viewsite', $syscontext);
    require_sesskey();
    if (!$dataformat) {
        throw new moodle_exception('missingparam', '', '', 'dataformat');
    }
    if ($courseid && !$DB->record_exists('course', ['id' => $courseid])) {
        $courseid = 0;
    }
    $rs = activity::export_all($since, $onlystudents, $courseid);
    $allcolumns = ['student' => get_string('student', $c), 'idnumber' => get_string('idnumber', $c), 'email' => get_string('email')] + $columns;
    $iterator = (function() use ($rs, $torow) {
        foreach ($rs as $log) {
            yield ['student' => fullname($log), 'idnumber' => $log->idnumber, 'email' => $log->email] + $torow($log);
        }
        $rs->close();
    })();
    $filename = 'actividad_' . ($onlystudents ? 'estudiantes' : 'usuarios') . '_'
        . ($courseid ? activity::course_slug($courseid) . '_' : '') . dashboard::period_slug($period);
    \core\dataformat::download_data($filename,
        $dataformat, $allcolumns, $iterator);
    die();
}

// ---------------------------------------------------------------------------------------------
// One user: who may see what.
// ---------------------------------------------------------------------------------------------
$user = core_user::get_user($userid, '*', MUST_EXIST);
if ($user->deleted) {
    throw new moodle_exception('userdeleted');
}
if ($dash->cansite) {
    $courseids = $courseid ? [$courseid] : null;
} else {
    // Teachers: only their own students, and only inside the courses they teach.
    $allowed = [];
    foreach ($dash->courses as $cid => $course) {
        if (is_enrolled(context_course::instance($cid), $user->id, '', false)) {
            $allowed[] = (int) $cid;
        }
    }
    if (!$allowed || ($courseid && !in_array($courseid, $allowed, true))) {
        throw new required_capability_exception($syscontext, 'local/neuronadash:viewsite', 'nopermissions', '');
    }
    $courseids = $courseid ? [$courseid] : $allowed;
}

$fullname = fullname($user);
$gap = max(5, (int) get_config($c, 'sessiongap') ?: 30) * MINSECS;

// Download of this user's activity.
if ($dataformat) {
    require_sesskey();
    [$where, $params] = activity::user_where($user->id, $since, $courseids);
    $rs = $DB->get_recordset_sql("SELECT " . activity::FIELDS . " FROM {logstore_standard_log} l
                                   WHERE $where ORDER BY l.timecreated DESC, l.id DESC", $params);
    $iterator = (function() use ($rs, $torow) {
        foreach ($rs as $log) {
            yield $torow($log);
        }
        $rs->close();
    })();
    // ASCII file name (accents in names break the download name in some browsers).
    $filename = preg_replace('/[^A-Za-z0-9_-]+/', '_', core_text::specialtoascii('actividad_' . $fullname . '_'
        . ($courseid ? activity::course_slug($courseid) . '_' : '') . dashboard::period_slug($period)));
    \core\dataformat::download_data($filename, $dataformat, $columns, $iterator);
    die();
}

$url = new moodle_url('/local/neuronadash/activity.php', ['userid' => $user->id, 'course' => $courseid, 'period' => $period]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('activityof', $c, $fullname));
$PAGE->set_heading(brand::title());
$PAGE->navbar->add(brand::title(), new moodle_url('/local/neuronadash/index.php'));
$PAGE->navbar->add($fullname);

// Summary.
[$total, $percourse] = activity::user_summary($user->id, $since, $courseids, $gap);
$courserows = [];
foreach ($percourse as $cid => $info) {
    $courserows[] = [
        'name' => activity::describe((object) ['eventname' => '', 'courseid' => $cid, 'contextlevel' => 0,
            'contextinstanceid' => 0, 'crud' => 'r'])['course'],
        'filterurl' => (new moodle_url($url, ['course' => $cid, 'page' => 0]))->out(false),
        'actions' => $info['actions'],
        'modules' => count($info['modules']),
        'submissions' => $info['submissions'],
        'time' => dashboard::duration($info['seconds']),
        'last' => dashboard::ago($info['last']),
    ];
}
usort($courserows, function($a, $b) { return $b['actions'] <=> $a['actions']; });

// Timeline (grouped by day).
$perpage = 200;
$count = activity::user_count($user->id, $since, $courseids);
$logs = activity::user_timeline($user->id, $since, $courseids, $perpage, $page * $perpage);
$days = [];
foreach ($logs as $log) {
    $key = userdate($log->timecreated, '%Y%m%d');
    if (!isset($days[$key])) {
        $days[$key] = ['label' => userdate($log->timecreated, get_string('strftimedaydate', 'langconfig')), 'items' => []];
    }
    $d = activity::describe($log);
    $loc = geo::locate($log->ip);
    $days[$key]['items'][] = [
        'time' => userdate($log->timecreated, get_string('strftimetime', 'langconfig')),
        'verb' => $d['verb'],
        'category' => $d['category'],
        'hasactivity' => $d['activity'] !== '',
        'activity' => $d['activity'],
        'type' => $d['typelc'],
        'hascourse' => $d['course'] !== '',
        'course' => $d['course'],
        'ip' => $log->ip,
        'location' => $loc,
        'haslocation' => $loc !== '',
    ];
}
foreach ($days as &$day) {
    $day['count'] = count($day['items']);
}
unset($day);

// Filters.
$periods = dashboard::period_options($period);
$courseoptions = [['id' => 0, 'name' => get_string('allcourses', $c), 'selected' => !$courseid]];
$visiblecourses = $dash->cansite ? array_keys($percourse + ($courseid ? [$courseid => 1] : []))
    : ($courseid ? array_merge([$courseid], $courseids) : $courseids);
foreach (array_unique($visiblecourses) as $cid) {
    $courseoptions[] = ['id' => $cid, 'selected' => (int) $cid === $courseid, 'name' => activity::describe((object) [
        'eventname' => '', 'courseid' => $cid, 'contextlevel' => 0, 'contextinstanceid' => 0, 'crud' => 'r'])['course']];
}

$pages = (int) ceil($count / $perpage);
$picture = new user_picture($user);
$picture->size = 100;
$context = [
    'fullname' => $fullname,
    'picture' => $picture->get_url($PAGE)->out(false),
    'email' => $dash->cansite ? $user->email : '',
    'hasemail' => $dash->cansite,
    'idnumber' => $user->idnumber,
    'hasid' => $dash->cansite && trim((string) $user->idnumber) !== '',
    'profileurl' => (new moodle_url('/user/profile.php', ['id' => $user->id]))->out(false),
    'lastaccess' => $user->lastaccess ? dashboard::ago((int) $user->lastaccess) : get_string('never'),
    'backurl' => (new moodle_url('/local/neuronadash/index.php'))->out(false),
    'kpis' => [
        ['value' => $total['logins'], 'label' => get_string('kpi_logins', $c)],
        ['value' => $total['actions'], 'label' => get_string('kpi_actions', $c)],
        ['value' => count($percourse), 'label' => get_string('kpi_courses', $c)],
        ['value' => $total['submissions'], 'label' => get_string('kpi_submissions', $c)],
        ['value' => dashboard::duration($total['seconds']), 'label' => get_string('kpi_time', $c)],
    ],
    'lastaction' => $total['last'] ? dashboard::ago($total['last']) : '',
    'courses' => $courserows,
    'hascourses' => !empty($courserows),
    'days' => array_values($days),
    'hasdays' => !empty($days),
    'count' => $count,
    'dbipcredit' => geo::needs_credit(),
    'formurl' => (new moodle_url('/local/neuronadash/activity.php'))->out(false),
    'userid' => $user->id,
    'periods' => $periods,
    'courseoptions' => $courseoptions,
    'download' => $OUTPUT->download_dataformat_selector(get_string('downloadactivity', $c),
        '/local/neuronadash/activity.php', 'dataformat',
        ['userid' => $user->id, 'course' => $courseid, 'period' => $period, 'sesskey' => sesskey()]),
    'haspaging' => $pages > 1,
    'pagelabel' => get_string('pageof', $c, ['page' => $page + 1, 'pages' => max(1, $pages)]),
    'hasprev' => $page > 0,
    'prevurl' => (new moodle_url($url, ['page' => $page - 1]))->out(false),
    'hasnext' => $page + 1 < $pages,
    'nexturl' => (new moodle_url($url, ['page' => $page + 1]))->out(false),
] + brand::context();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronadash/activity', $context);
echo $OUTPUT->footer();
