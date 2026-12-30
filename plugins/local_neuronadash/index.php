<?php
/**
 * Neurona dashboard: platform activity (managers) and teaching overview (teachers).
 */
require(__DIR__ . '/../../config.php');

use local_neuronadash\local\brand;
use local_neuronadash\local\dashboard;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guestsarenotallowed');
}

$calmonth = optional_param('cal', 0, PARAM_INT);
$courseid = optional_param('course', 0, PARAM_INT);
$period = optional_param('period', 30, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$apage = optional_param('apage', 0, PARAM_INT);
$who = optional_param('who', 's', PARAM_ALPHA);
$aperiod = optional_param('aperiod', 7, PARAM_INT);
$acourse = optional_param('acourse', 0, PARAM_INT);

$context = context_system::instance();
$url = new moodle_url('/local/neuronadash/index.php');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(brand::title());
$PAGE->set_heading(brand::title());
$PAGE->add_body_class('nvd-page');

$dash = new dashboard($USER);
if (!$dash->has_access()) {
    throw new required_capability_exception($context, 'local/neuronadash:viewsite', 'nopermissions', '');
}

// CSV export of the dedication table (only for the user's own teaching courses).
if ($download === 'csv' && brand::enabled('enablededication')) {
    require_sesskey();
    if (!isset($dash->courses[$courseid])) {
        throw new moodle_exception('invalidcourseid');
    }
    $period = in_array($period, [7, 30, 90, 365], true) ? $period : 30;
    $gap = max(5, (int) get_config('local_neuronadash', 'sessiongap') ?: 30) * MINSECS;
    $rows = $dash->dedication_rows($courseid, $period, $gap);
    $columns = [
        'fullname' => get_string('student', 'local_neuronadash'),
        'hours' => get_string('csv_hours', 'local_neuronadash'),
        'time' => get_string('timespent', 'local_neuronadash'),
        'sessions' => get_string('sessions', 'local_neuronadash'),
        'average' => get_string('avgsession', 'local_neuronadash'),
        'lastaccess' => get_string('lastaccess', 'local_neuronadash'),
    ];
    $export = array_map(function($r) {
        return [
            'fullname' => $r['fullname'],
            'hours' => round($r['seconds'] / HOURSECS, 2),
            'time' => $r['time'],
            'sessions' => $r['sessions'],
            'average' => $r['average'],
            'lastaccess' => $r['lastaccess'],
        ];
    }, $rows);
    $course = $dash->courses[$courseid];
    \core\dataformat::download_data(
        preg_replace('/[^A-Za-z0-9_-]+/', '_', core_text::specialtoascii('dedicacion_' . $course->shortname . '_' . $period . 'd')),
        'csv', $columns, $export);
    die();
}

$now = usergetdate(time());
$context = [
    'greeting' => get_string('greeting', 'local_neuronadash', s($USER->firstname)),
    'today' => userdate(time(), get_string('strftimedaydate', 'langconfig')),
    'cansite' => $dash->cansite,
    'canmanage' => brand::enabled('enablemanage') && has_capability('local/neuronadash:manage', $context),
    'manageurl' => (new moodle_url('/local/neuronadash/manage.php'))->out(false),
    'sheetsurl' => (new moodle_url('/local/neuronadash/course.php'))->out(false),
    'certificates' => dashboard::certificates_link(),
    'isteacher' => !empty($dash->courses),
    'site' => $dash->cansite ? $dash->site(max(0, $apage), $who !== 'a', $aperiod, $acourse) : null,
    'teach' => !empty($dash->courses) ? $dash->teaching($calmonth, $courseid, $period) : null,
    'sections' => dashboard::sections($dash->cansite, !empty($dash->courses)),
    'refreshseconds' => 60,
    'showdedication' => brand::enabled('enablededication'),
] + brand::context();
$context['hastabs'] = true;

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronadash/dashboard', $context);
echo $OUTPUT->footer();
