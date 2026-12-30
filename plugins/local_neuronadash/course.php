<?php
/**
 * Course sheet: which activities every student has done and which ones are missing, with export.
 */
require(__DIR__ . '/../../config.php');

use local_neuronadash\local\brand;
use local_neuronadash\local\dashboard;
use local_neuronadash\local\data;
use local_neuronadash\local\progress;

require_login(null, false);
if (isguestuser()) {
    throw new require_login_exception('guestsarenotallowed');
}

$id = optional_param('id', 0, PARAM_INT);
$view = optional_param('view', 's', PARAM_ALPHA) === 'a' ? 'a' : 's';
$show = optional_param('show', 'all', PARAM_ALPHA);
$q = trim(optional_param('q', '', PARAM_TEXT));
$page = max(0, optional_param('page', 0, PARAM_INT));
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
$show = in_array($show, ['all', 'missing', 'late', 'done'], true) ? $show : 'all';
$c = 'local_neuronadash';
$perpage = 20;

$syscontext = context_system::instance();
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('report');
$PAGE->add_body_class('nvd-page');
$dash = new dashboard($USER);
if (!$dash->has_access()) {
    throw new required_capability_exception($syscontext, 'local/neuronadash:viewsite', 'nopermissions', '');
}

// Managers may open any course; teachers, only the ones they teach.
$choices = [];
foreach ($dash->courses as $course) {
    $choices[$course->id] = format_string($course->fullname);
}
if ($dash->cansite) {
    foreach ($DB->get_records_select('course', 'id <> ?', [SITEID], 'startdate DESC, id DESC', 'id, fullname') as $course) {
        $choices[$course->id] = $choices[$course->id] ?? format_string($course->fullname);
    }
}
if (!$id) {
    $id = (int) array_key_first($choices);
}
if ($id && !isset($choices[$id])) {
    throw new required_capability_exception($syscontext, 'local/neuronadash:viewsite', 'nopermissions', '');
}
$base = new moodle_url('/local/neuronadash/course.php', ['id' => $id]);
$PAGE->set_url(new moodle_url($base, ['view' => $view, 'show' => $show, 'q' => $q, 'page' => $page]));
$PAGE->set_title(get_string('coursesheet', $c));
$PAGE->set_heading(brand::title());
$PAGE->navbar->add(brand::title(), new moodle_url('/local/neuronadash/index.php'));
$PAGE->navbar->add(get_string('coursesheet', $c));

$fields = 'u.id, u.picture, u.imagealt, u.email, u.idnumber, ' . implode(', ', array_map(function($f) {
    return 'u.' . $f;
}, \core_user\fields::get_name_fields()));
$progress = $id ? new progress(get_course($id), $fields) : null;

$label = function(string $state) use ($c): string {
    return get_string('state_' . $state, $c);
};
$shortdate = function(int $time): string {
    return $time ? userdate($time, get_string('strftimedatefullshort', 'langconfig')) : '';
};

if ($dataformat && $progress) {
    require_sesskey();
    $columns = ['student' => get_string('student', $c)];
    if ($dash->cansite) {
        $columns += ['idnumber' => get_string('idnumber', $c), 'email' => get_string('email')];
    }
    $columns += ['percent' => get_string('progress_percent', $c), 'done' => get_string('progress_done', $c),
        'missing' => get_string('progress_missing', $c), 'late' => get_string('progress_late', $c)];
    foreach ($progress->cms as $cm) {
        $columns['cm' . $cm->id] = html_entity_decode($cm->get_formatted_name(), ENT_QUOTES, 'UTF-8');
    }
    $rows = [];
    foreach ($progress->students as $u) {
        $sum = $progress->student($u->id);
        $row = ['student' => fullname($u)];
        if ($dash->cansite) {
            $row += ['idnumber' => $u->idnumber, 'email' => $u->email];
        }
        $row += ['percent' => $sum['percent'], 'done' => $sum['done'], 'missing' => $sum['missing'], 'late' => $sum['late']];
        foreach ($progress->cms as $cm) {
            $row['cm' . $cm->id] = $label($progress->state($u->id, $cm->id));
        }
        $rows[] = $row;
    }
    \core\dataformat::download_data('avance_' . \local_neuronadash\local\activity::course_slug($id), $dataformat, $columns, $rows);
    die();
}

$context = [
    'backurl' => (new moodle_url('/local/neuronadash/index.php'))->out(false),
    'formurl' => (new moodle_url('/local/neuronadash/course.php'))->out(false),
    'hascourse' => (bool) $progress,
    'view' => $view,
    'courseid' => $id,
    'coursename' => $id ? $choices[$id] : '',
    'courseurl' => (new moodle_url('/course/view.php', ['id' => $id]))->out(false),
    'courseoptions' => array_map(function($cid) use ($choices, $id) {
        return ['id' => $cid, 'name' => $choices[$cid], 'selected' => (int) $cid === $id];
    }, array_keys($choices)),
] + brand::context();

if ($progress) {
    $lastaccess = data::course_last_access($id);
    $all = [];
    $percents = $complete = $withlate = 0;
    foreach ($progress->students as $uid => $u) {
        $sum = $progress->student($uid);
        $all[$uid] = $sum;
        $percents += $sum['percent'];
        $complete += $sum['total'] && $sum['done'] === $sum['total'] ? 1 : 0;
        $withlate += $sum['late'] ? 1 : 0;
    }
    $count = count($all);
    $context += [
        'kpis' => [
            ['value' => $count, 'label' => get_string('students', $c)],
            ['value' => count($progress->cms), 'label' => get_string('progress_counted', $c)],
            ['value' => ($count ? (int) round($percents / $count) : 0) . '%', 'label' => get_string('progress_average', $c)],
            ['value' => $complete, 'label' => get_string('progress_complete', $c)],
            ['value' => $withlate, 'label' => get_string('progress_withlate', $c)],
        ],
        'hasdata' => $count && $progress->cms,
        'noactivities' => !$progress->cms,
        'nostudents' => $progress->cms && !$count,
        'untrackednote' => $progress->untracked ? get_string('progress_untracked', $c, $progress->untracked) : '',
        'viewstudents' => $view === 's',
        'tabs' => [
            ['name' => get_string('progress_bystudent', $c), 'url' => $base->out(false), 'active' => $view === 's'],
            ['name' => get_string('progress_byactivity', $c), 'url' => (new moodle_url($base, ['view' => 'a']))->out(false),
                'active' => $view === 'a'],
        ],
        'download' => $count && $progress->cms ? $OUTPUT->download_dataformat_selector(get_string('progress_download', $c),
            '/local/neuronadash/course.php', 'dataformat', ['id' => $id, 'sesskey' => sesskey()]) : '',
    ];

    if ($view === 's') {
        $needle = core_text::strtolower(core_text::specialtoascii($q));
        $rows = [];
        foreach ($progress->students as $uid => $u) {
            $sum = $all[$uid];
            if (($show === 'missing' && !$sum['missing']) || ($show === 'late' && !$sum['late'])
                    || ($show === 'done' && !($sum['total'] && $sum['done'] === $sum['total']))) {
                continue;
            }
            $name = fullname($u);
            if ($needle !== '' && strpos(core_text::strtolower(core_text::specialtoascii($name)) . ' ' . $u->idnumber, $needle) === false) {
                continue;
            }
            $rows[] = ['u' => $u, 'name' => $name, 'sum' => $sum];
        }
        // Whoever needs attention goes first.
        usort($rows, function($a, $b) {
            return $b['sum']['late'] <=> $a['sum']['late'] ?: $a['sum']['percent'] <=> $b['sum']['percent']
                ?: strcoll($a['name'], $b['name']);
        });
        $found = count($rows);
        $pages = max(1, (int) ceil($found / $perpage));
        $page = min($page, $pages - 1);
        $context['rows'] = array_map(function($r) use ($progress, $label, $shortdate, $lastaccess, $id, $c) {
            $uid = (int) $r['u']->id;
            $missing = $finished = [];
            foreach ($progress->cms as $cm) {
                $state = $progress->state($uid, $cm->id);
                if ($state === progress::NA) {
                    continue;
                }
                $due = $progress->due($uid, $cm->id);
                $item = [
                    'name' => $cm->get_formatted_name(),
                    'type' => $cm->modfullname,
                    'url' => $cm->url ? $cm->url->out(false) : '',
                    'hasurl' => (bool) $cm->url,
                    'state' => $state,
                    'label' => $label($state),
                    'due' => $state !== progress::DONE && $due ? get_string('progress_due', $c, $shortdate($due)) : '',
                ];
                if ($state === progress::DONE) {
                    $finished[] = $item;
                } else {
                    $missing[] = $item;
                }
            }
            $order = [progress::LATE => 0, progress::FAILED => 1, progress::PENDING => 2, progress::SENT => 3];
            usort($missing, function($a, $b) use ($order) { return $order[$a['state']] <=> $order[$b['state']]; });
            $la = (int) ($lastaccess[$uid] ?? 0);
            return $r['sum'] + [
                'uid' => $uid,
                'fullname' => $r['name'],
                'picture' => dashboard::picture($r['u'], 35),
                'activityurl' => (new moodle_url('/local/neuronadash/activity.php', ['userid' => $uid, 'course' => $id]))->out(false),
                'lastaccess' => $la ? dashboard::ago($la) : get_string('never'),
                'todo' => $missing,
                'todocount' => count($missing),
                'hastodo' => !empty($missing),
                'finished' => $finished,
                'hasfinished' => !empty($finished),
                'complete' => $r['sum']['total'] && $r['sum']['done'] === $r['sum']['total'],
                'fraction' => $r['sum']['done'] . ' / ' . $r['sum']['total'],
            ];
        }, array_slice($rows, $page * $perpage, $perpage));
        $pageurl = new moodle_url($base, ['show' => $show, 'q' => $q]);
        $context += [
            'hasrows' => $found > 0,
            'found' => $found,
            'q' => $q,
            'shows' => array_map(function($k) use ($show, $c) {
                return ['value' => $k, 'label' => get_string('progress_show_' . $k, $c), 'selected' => $k === $show];
            }, ['all', 'missing', 'late', 'done']),
            'haspaging' => $pages > 1,
            'pagelabel' => get_string('pageof', $c, ['page' => $page + 1, 'pages' => $pages]),
            'hasprev' => $page > 0,
            'prevurl' => (new moodle_url($pageurl, ['page' => $page - 1]))->out(false),
            'hasnext' => $page + 1 < $pages,
            'nexturl' => (new moodle_url($pageurl, ['page' => $page + 1]))->out(false),
        ];
    } else {
        $names = [];
        foreach ($progress->students as $uid => $u) {
            $names[$uid] = fullname($u);
        }
        core_collator::asort($names);
        $modinfo = get_fast_modinfo($id);
        $context['activities'] = array_values(array_map(function($cm) use ($progress, $names, $label, $modinfo, $id) {
            $who = [];
            foreach ($names as $uid => $name) {
                $state = $progress->state($uid, $cm->id);
                if (in_array($state, [progress::LATE, progress::FAILED, progress::PENDING, progress::SENT], true)) {
                    $who[] = ['fullname' => $name, 'state' => $state, 'label' => $label($state),
                        'url' => (new moodle_url('/local/neuronadash/activity.php', ['userid' => $uid, 'course' => $id]))->out(false)];
                }
            }
            $sum = $progress->activity($cm->id);
            return $sum + [
                'name' => $cm->get_formatted_name(),
                'type' => $cm->modfullname,
                'section' => get_section_name($modinfo->get_course(), $modinfo->get_section_info($cm->sectionnum)),
                'url' => $cm->url ? $cm->url->out(false) : '',
                'hasurl' => (bool) $cm->url,
                'fraction' => $sum['done'] . ' / ' . $sum['total'],
                'who' => $who,
                'whocount' => count($who),
                'haswho' => !empty($who),
            ];
        }, $progress->cms));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronadash/course', $context);
echo $OUTPUT->footer();
