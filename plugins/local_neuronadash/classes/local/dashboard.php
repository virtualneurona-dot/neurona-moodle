<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Builds the template context of the dashboard page (and of the summary block).
 */
class dashboard {

    const C = 'local_neuronadash';

    /** Students shown in the dedication table before "See more". */
    const DEDICATION_ROWS = 6;

    /** Inline SVG icons (trusted constants). */
    const ICONS = [
        'online' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
        'login' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
        'alert' => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.5"/>',
        'newuser' => '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-7 7-7s7 3 7 7"/><path d="M19 8v6M16 11h6"/>',
        'course' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5V21h16"/>',
        'grade' => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'attendance' => '<rect x="4" y="5" width="16" height="16" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/><path d="M9 15l2 2 4-4"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="16" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    ];

    /** @var \stdClass */
    protected $user;
    /** @var bool */
    public $cansite;
    /** @var \stdClass[] */
    public $courses;

    public function __construct(\stdClass $user) {
        $this->user = $user;
        $this->cansite = has_capability('local/neuronadash:viewsite', \context_system::instance(), $user);
        $this->courses = data::teaching_courses($user->id);
    }

    /** Link to the certificates plugin, when it is installed and the user may manage it. */
    public static function certificates_link(): array {
        if (!get_capability_info('local/neuronacert:manage') || !has_capability('local/neuronacert:manage', \context_system::instance())) {
            return [];
        }
        return [['name' => get_string('certificates', 'local_neuronacert'),
            'url' => (new \moodle_url('/local/neuronacert/index.php'))->out(false)]];
    }

    /**
     * Parts of the page for the floating menu, in the order they appear.
     */
    public static function sections(bool $cansite, bool $isteacher): array {
        $all = [
            ['nvd-teach', 'section_teach', $isteacher],
            ['nvd-grading', 'gradingqueue', $isteacher],
            ['nvd-attendance', 'attendancecontrol', $isteacher && data::attendance_available()],
            ['nvd-site', 'section_site', $cansite],
            ['nvd-students', 'studentsactivity', $cansite],
            ['nvd-calendar', 'section_calendar', $isteacher && brand::enabled('enablecalendar')],
            ['nvd-dedication', 'dedication', $isteacher && brand::enabled('enablededication')],
        ];
        $out = [];
        foreach ($all as [$id, $string, $show]) {
            if ($show) {
                $out[] = ['id' => $id, 'name' => get_string($string, self::C)];
            }
        }
        return $out;
    }

    public function has_access(): bool {
        return $this->cansite || !empty($this->courses);
    }

    /* ---------------------------------------------------------------------------------------- */

    protected static function icon(string $key): string {
        return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"'
            . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . self::ICONS[$key] . '</svg>';
    }

    protected static function kpi(string $icon, string $tone, $value, string $label, string $hint = '', ?\moodle_url $url = null): array {
        return [
            'icon' => self::icon($icon), 'tone' => $tone, 'value' => $value, 'label' => $label,
            'hint' => $hint, 'hashint' => $hint !== '', 'hasurl' => (bool) $url, 'url' => $url ? $url->out(false) : '',
        ];
    }

    /**
     * "hace 3 min", "hace 2 h"... in the user's language.
     */
    public static function ago(int $time): string {
        $diff = max(0, time() - $time);
        if ($diff < MINSECS) {
            return get_string('justnow', self::C);
        }
        if ($diff < HOURSECS) {
            return get_string('minutesago', self::C, (int) floor($diff / MINSECS));
        }
        if ($diff < DAYSECS) {
            return get_string('hoursago', self::C, (int) floor($diff / HOURSECS));
        }
        return userdate($time, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * 3 h 25 min / 12 min.
     */
    public static function duration(int $seconds): string {
        $h = intdiv($seconds, HOURSECS);
        $m = intdiv($seconds % HOURSECS, MINSECS);
        if ($h) {
            return get_string('durationhm', self::C, ['h' => $h, 'm' => $m]);
        }
        return get_string('durationm', self::C, $m);
    }

    /**
     * Smooth line chart as inline SVG (scales to its container, accessible text alternative).
     *
     * @param string[] $labels
     * @param int[] $values
     */
    public static function line_svg(array $labels, array $values, string $title): string {
        $n = count($values);
        if (!$n) {
            return '';
        }
        $w = 640; $h = 260; $left = 40; $right = 16; $top = 16; $bottom = 34;
        $max = max(1, max($values));
        $step = max(1, (int) ceil($max / 4));
        $ymax = $step * 4;
        $px = function($i) use ($n, $w, $left, $right) {
            return $n > 1 ? $left + $i * ($w - $left - $right) / ($n - 1) : ($w / 2);
        };
        $py = function($v) use ($ymax, $h, $top, $bottom) {
            return $top + (1 - $v / $ymax) * ($h - $top - $bottom);
        };
        $pts = [];
        foreach (array_values($values) as $i => $v) {
            $pts[] = [$px($i), $py($v)];
        }
        // Catmull-Rom spline converted to cubic Bézier segments.
        $d = sprintf('M%.1f %.1f', $pts[0][0], $pts[0][1]);
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $pts[max(0, $i - 1)]; $p1 = $pts[$i]; $p2 = $pts[$i + 1]; $p3 = $pts[min($n - 1, $i + 2)];
            $c1y = min($py(0), $p1[1] + ($p2[1] - $p0[1]) / 6);
            $c2y = min($py(0), $p2[1] - ($p3[1] - $p1[1]) / 6);
            $d .= sprintf(' C%.1f %.1f %.1f %.1f %.1f %.1f',
                $p1[0] + ($p2[0] - $p0[0]) / 6, $c1y, $p2[0] - ($p3[0] - $p1[0]) / 6, $c2y, $p2[0], $p2[1]);
        }
        $area = $d . sprintf(' L%.1f %.1f L%.1f %.1f Z', $pts[$n - 1][0], $py(0), $pts[0][0], $py(0));
        $id = 'nvdg' . substr(md5($title . implode(',', $values)), 0, 8);

        $svg = '<svg class="nvd__svgchart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . s($title) . '">';
        $svg .= '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0" stop-color="var(--nvd-p)" stop-opacity=".32"/>'
            . '<stop offset="1" stop-color="var(--nvd-p)" stop-opacity="0"/></linearGradient></defs>';
        for ($g = 0; $g <= 4; $g++) {
            $y = $py($g * $step);
            $svg .= sprintf('<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" class="nvd__grid-line"/>', $left, $w - $right, $y, $y);
            $svg .= sprintf('<text x="%d" y="%.1f" class="nvd__axis" text-anchor="end">%d</text>', $left - 8, $y + 4, $g * $step);
        }
        $svg .= '<path d="' . $area . '" fill="url(#' . $id . ')"/>';
        $svg .= '<path d="' . $d . '" class="nvd__line"/>';
        foreach ($pts as $i => [$x, $y]) {
            $tip = s($labels[$i] . ': ' . $values[$i]);
            $svg .= sprintf('<g class="nvd__pt"><circle cx="%.1f" cy="%.1f" r="12" class="nvd__hit"><title>%s</title></circle>'
                . '<circle cx="%.1f" cy="%.1f" r="4" class="nvd__dotp"/></g>', $x, $y, $tip, $x, $y);
            if ($i % 2 === ($n - 1) % 2) {
                $svg .= sprintf('<text x="%.1f" y="%d" class="nvd__axis" text-anchor="middle">%s</text>', $x, $h - 10, s($labels[$i]));
            }
        }
        return $svg . '</svg>';
    }

    /**
     * Tiny sparkline (inline SVG) for the summary block.
     */
    public static function spark_svg(array $values, string $title): string {
        $n = count($values);
        if ($n < 2) {
            return '';
        }
        $w = 200; $h = 46; $max = max(1, max($values));
        $pts = [];
        foreach (array_values($values) as $i => $v) {
            $pts[] = sprintf('%.1f,%.1f', $i * $w / ($n - 1), 4 + (1 - $v / $max) * ($h - 8));
        }
        $line = implode(' ', $pts);
        return '<svg class="nvdb__spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="'
            . s($title) . '"><polygon points="0,' . $h . ' ' . $line . ' ' . $w . ',' . $h . '" class="nvdb__spark-area"/>'
            . '<polyline points="' . $line . '" class="nvdb__spark-line"/></svg>';
    }

    /**
     * Context of the summary block.
     */
    public function summary(): array {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $out = ['style' => brand::style(), 'cansite' => $this->cansite, 'isteacher' => !empty($this->courses), 'dbipcredit' => geo::needs_credit(),
            'url' => (new \moodle_url('/local/neuronadash/index.php'))->out(false)];
        $today = usergetmidnight(time());

        if ($this->cansite) {
            $minutes = max(1, (int) get_config(self::C, 'onlineminutes') ?: 5);
            [$online, $users] = data::online_users($minutes, 6);
            $avatars = [];
            foreach ($users as $u) {
                $avatars[] = ['picture' => self::picture($u, 35), 'fullname' => fullname($u)];
            }
            $logins = data::count_logins($today);
            $yesterday = data::count_logins($today - DAYSECS, false, $today);
            $trend = $yesterday ? (int) round(100 * ($logins - $yesterday) / $yesterday) : null;
            $days = data::logins_per_day(7);
            [, $recent, $recentusers] = data::logins(time() - 7 * DAYSECS, 0, 15);
            $last = [];
            foreach ($recent as $log) {
                if ($log->eventname !== data::LOGIN_OK || !isset($recentusers[$log->userid]) || count($last) >= 3
                        || isset($last[$log->userid])) {
                    continue;
                }
                $u = $recentusers[$log->userid];
                $loc = geo::locate($log->ip);
                $last[$log->userid] = ['fullname' => fullname($u), 'picture' => self::picture($u, 35), 'ago' => self::ago((int) $log->timecreated),
                    'location' => $loc, 'haslocation' => $loc !== '',
                    'url' => (new \moodle_url('/local/neuronadash/activity.php', ['userid' => $u->id]))->out(false)];
            }
            $failed = data::count_logins($today, true);
            $out['site'] = [
                'online' => $online,
                'avatars' => $avatars,
                'hasavatars' => !empty($avatars),
                'logins' => $logins,
                'hastrend' => $trend !== null,
                'trendup' => $trend !== null && $trend >= 0,
                'trend' => $trend === null ? '' : abs($trend) . '%',
                'failed' => $failed,
                'hasfailed' => $failed > 0,
                'newusers' => data::count_new_users(time() - 7 * DAYSECS),
                'spark' => self::spark_svg(array_column($days, 'total'), get_string('chart_title', self::C)),
                'sparktotal' => array_sum(array_column($days, 'total')),
                'last' => array_values($last),
                'haslast' => !empty($last),
            ];
        }

        if ($this->courses) {
            $ids = array_keys($this->courses);
            $pending = data::pending_grading($ids);
            $pendingtotal = 0;
            $tasks = [];
            foreach ($pending as $p) {
                $pendingtotal += (int) $p->pending;
            }
            foreach (array_slice(array_values($pending), 0, 3) as $p) {
                $tasks[] = ['name' => format_string($p->name), 'course' => format_string($this->courses[$p->course]->shortname),
                    'pending' => (int) $p->pending,
                    'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $p->cmid, 'action' => 'grading']))->out(false)];
            }
            $hasatt = data::attendance_available();
            $untaken = $hasatt ? data::attendance_sessions($ids, 'untaken', 50) : [];
            $next = $hasatt ? data::attendance_sessions($ids, 'upcoming', 1) : [];
            $nextsession = null;
            if ($next) {
                $s = reset($next);
                $nextsession = ['when' => userdate($s->sessdate, get_string('strftimedaydatetime', 'langconfig')),
                    'course' => format_string($this->courses[$s->course]->shortname)];
            }
            $firstuntaken = null;
            if ($untaken) {
                $s = reset($untaken);
                $firstuntaken = (new \moodle_url('/mod/attendance/take.php', ['id' => $s->cmid, 'sessionid' => $s->id,
                    'grouptype' => 0]))->out(false);
            }
            $inactive = data::inactive_students($ids, 7);
            $events = calendar_get_events(time(), time() + 14 * DAYSECS, [$this->user->id], true,
                array_values(array_unique(array_merge([SITEID], $ids))), true, true);
            usort($events, function($a, $b) { return $a->timestart <=> $b->timestart; });
            $ev = $events ? reset($events) : null;
            $out['teach'] = [
                'courses' => count($this->courses),
                'pending' => $pendingtotal,
                'haspending' => $pendingtotal > 0,
                'tasks' => $tasks,
                'hastasks' => !empty($tasks),
                'attendance' => $hasatt,
                'untaken' => count($untaken),
                'hasuntaken' => !empty($untaken),
                'takeurl' => $firstuntaken,
                'inactive' => $inactive['total'],
                'hasinactive' => $inactive['total'] > 0,
                'hasnextsession' => (bool) $nextsession,
                'nextsession' => $nextsession,
                'hasevent' => (bool) $ev,
                'event' => $ev ? ['name' => format_string($ev->name),
                    'when' => userdate($ev->timestart, get_string('strftimedaydatetime', 'langconfig'))] : null,
            ];
        }
        return $out;
    }

    public static function picture(\stdClass $user, int $size = 64): string {
        global $PAGE;
        $pic = new \user_picture($user);
        $pic->size = $size;
        return $pic->get_url($PAGE)->out(false);
    }

    /* ---------------------------------------------------------------------------------------- */

    /**
     * Connected users widget (also returned by online.php for the auto-refresh).
     */
    public function online(): array {
        $minutes = max(1, (int) get_config(self::C, 'onlineminutes') ?: 5);
        [$count, $users] = data::online_users($minutes, 30);
        $rows = [];
        foreach ($users as $u) {
            $rows[] = [
                'fullname' => fullname($u),
                'picture' => self::picture($u),
                'profileurl' => (new \moodle_url('/user/profile.php', ['id' => $u->id]))->out(false),
                'ago' => self::ago((int) $u->lastaccess),
                'ip' => $u->lastip,
                'hasip' => !empty($u->lastip),
                'iplookupurl' => (new \moodle_url('/iplookup/index.php', ['ip' => $u->lastip, 'user' => $u->id]))->out(false),
                'location' => geo::locate($u->lastip),
                'isme' => ((int) $u->id === (int) $this->user->id),
            ];
        }
        foreach ($rows as &$r) {
            $r['haslocation'] = $r['location'] !== '';
        }
        unset($r);
        return [
            'count' => $count,
            'users' => $rows,
            'hasusers' => !empty($rows),
            'more' => max(0, $count - count($rows)),
            'hasmore' => $count > count($rows),
            'windowlabel' => get_string('onlinewindow', self::C, $minutes),
        ];
    }

    /**
     * Platform section: KPIs, chart, connected users and access log.
     */
    public function site(int $apage = 0, bool $onlystudents = true, int $aperiod = 7, int $acourse = 0): array {
        global $OUTPUT;
        $today = usergetmidnight(time());
        $period = 30 * DAYSECS;
        $online = $this->online();

        $failedtoday = data::count_logins($today, true);
        $kpis = [
            self::kpi('online', 'brand', $online['count'], get_string('kpi_online', self::C), $online['windowlabel']),
            self::kpi('login', 'sky', data::count_logins($today), get_string('kpi_loginstoday', self::C)),
            self::kpi('alert', $failedtoday ? 'coral' : 'mint', $failedtoday, get_string('kpi_failedtoday', self::C)),
            self::kpi('newuser', 'violet', data::count_new_users(time() - $period), get_string('kpi_newusers', self::C),
                '', new \moodle_url('/admin/user.php', ['tsort' => 'timecreated', 'dir' => 'DESC'])),
        ];

        // Chart: successful logins per day (own SVG, no external library).
        $days = data::logins_per_day(14);
        $chart = self::line_svg(
            array_map(function($d) {
                return userdate($d['time'], get_string('strftimedateshortmonthabbr', 'langconfig'));
            }, $days),
            array_column($days, 'total'),
            get_string('chart_title', self::C)
        );

        return [
            'kpis' => $kpis,
            'online' => $online,
            'onlineurl' => (new \moodle_url('/local/neuronadash/online.php', ['sesskey' => sesskey()]))->out(false),
            'geonotice' => geo::notice(),
            'hasgeonotice' => geo::notice() !== '',
            'dbipcredit' => geo::needs_credit(),
            'students' => $this->students_overview($apage, $onlystudents, $aperiod, $acourse),
            'chart' => $chart,
            'chartdays' => array_map(function($d) {
                return ['label' => userdate($d['time'], get_string('strftimedateshortmonthabbr', 'langconfig')), 'value' => $d['total']];
            }, $days),
        ];
    }

    /** Assignments shown before the "see more" toggle. */
    const GRADING_VISIBLE = 6;
    /** Rows of course cards shown before "see more", and the most columns the grid can have (see styles.css). */
    const COURSE_ROWS = 4;
    const COURSE_MAXCOLS = 6;

    /** Activity periods: 1 = today, N = last N days, 0 = all time. */
    const PERIODS = [1, 7, 30, 90, 365, 0];

    public static function valid_period(int $period, int $default = 7): int {
        return in_array($period, self::PERIODS, true) ? $period : $default;
    }

    /**
     * Start of a period (0 = since the platform exists).
     */
    public static function period_since(int $period): int {
        if ($period === 0) {
            return 0;
        }
        return $period === 1 ? usergetmidnight(time()) : time() - $period * DAYSECS;
    }

    public static function period_label(int $period): string {
        if ($period === 0) {
            return get_string('alltime', self::C);
        }
        return $period === 1 ? get_string('today') : get_string('lastdays', self::C, $period);
    }

    /**
     * Options for a period <select>.
     */
    public static function period_options(int $selected): array {
        return array_map(function($p) use ($selected) {
            return ['value' => $p, 'label' => self::period_label($p), 'selected' => $p === $selected];
        }, self::PERIODS);
    }

    /**
     * Short ASCII text for file names: hoy, 7d, 30d, todo.
     */
    public static function period_slug(int $period): string {
        return $period === 0 ? 'todo' : ($period === 1 ? 'hoy' : $period . 'd');
    }

    /**
     * "Activity per student" table with export of everybody's activity.
     */
    public function students_overview(int $page, bool $onlystudents, int $period, int $courseid = 0): array {
        global $DB, $OUTPUT;
        $period = self::valid_period($period);
        $since = self::period_since($period);
        $perpage = 15;
        $allcourses = activity::all_courses();
        if (!isset($allcourses[$courseid])) {
            $courseid = 0;
        }
        $courseoptions = [['id' => 0, 'name' => get_string('allcourses', self::C), 'selected' => !$courseid]];
        foreach ($allcourses as $cid => $name) {
            $courseoptions[] = ['id' => $cid, 'name' => $name, 'selected' => $cid === $courseid];
        }
        [$total, $rows] = activity::users_overview($since, $onlystudents, $page, $perpage, $courseid);
        $users = [];
        if ($rows) {
            $fields = \core_user\fields::for_userpic()->get_sql('u', false, '', '', false)->selects;
            [$in, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
            $users = $DB->get_records_sql("SELECT $fields FROM {user} u WHERE u.id $in", $params);
        }
        $out = [];
        foreach ($rows as $uid => $r) {
            if (!isset($users[$uid])) {
                continue;
            }
            $out[] = [
                'fullname' => fullname($users[$uid]),
                'picture' => self::picture($users[$uid], 35),
                'url' => (new \moodle_url('/local/neuronadash/activity.php',
                    ['userid' => $uid, 'period' => $period, 'course' => $courseid]))->out(false),
                'logins' => (int) $r->logins,
                'actions' => (int) $r->actions,
                'courses' => (int) $r->courses,
                'modules' => (int) $r->modules,
                'last' => self::ago((int) $r->lastaction),
            ];
        }
        $base = new \moodle_url('/local/neuronadash/index.php', ['who' => $onlystudents ? 's' : 'a', 'aperiod' => $period, 'acourse' => $courseid]);
        $pages = (int) ceil($total / $perpage);
        $form = (new \moodle_url('/local/neuronadash/index.php'))->out(false);
        $who = [];
        foreach (['s' => get_string('onlystudents', self::C), 'a' => get_string('allusers', self::C)] as $k => $label) {
            $who[] = ['label' => $label, 'active' => ($k === 's') === $onlystudents,
                'url' => (new \moodle_url($base, ['who' => $k]))->out(false) . '#nvd-students'];
        }
        return [
            'rows' => $out,
            'hasrows' => !empty($out),
            'total' => $total,
            'periodoptions' => self::period_options($period),
            'courseoptions' => $courseoptions,
            'hascourse' => $courseid > 0,
            'coursename' => $courseid ? $allcourses[$courseid] : '',
            'formurl' => $form,
            'who' => $onlystudents ? 's' : 'a',
            'whoswitch' => $who,
            'download' => $OUTPUT->download_dataformat_selector(get_string('downloadall', self::C),
                '/local/neuronadash/activity.php', 'dataformat',
                ['all' => 1, 'period' => $period, 'course' => $courseid, 'students' => $onlystudents ? 1 : 0,
                    'sesskey' => sesskey()]),
            'haspaging' => $pages > 1,
            'pagelabel' => get_string('pageof', self::C, ['page' => $page + 1, 'pages' => max(1, $pages)]),
            'hasprev' => $page > 0,
            'prevurl' => (new \moodle_url($base, ['apage' => $page - 1]))->out(false) . '#nvd-students',
            'hasnext' => $page + 1 < $pages,
            'nexturl' => (new \moodle_url($base, ['apage' => $page + 1]))->out(false) . '#nvd-students',
        ];
    }

    /* ---------------------------------------------------------------------------------------- */

    /**
     * Teaching section: KPIs, courses, grading queue, attendance, calendar and dedication.
     */
    public function teaching(int $calmonth, int $courseid, int $period): array {
        global $OUTPUT;
        $courseids = array_keys($this->courses);
        $pending = data::pending_grading($courseids);
        $hasattendance = data::attendance_available();
        $untaken = $hasattendance ? data::attendance_sessions($courseids, 'untaken') : [];
        $upcoming = $hasattendance ? data::attendance_sessions($courseids, 'upcoming', 6) : [];
        $rates = $hasattendance ? data::attendance_rate($courseids) : [];
        $inactive = data::inactive_students($courseids, 7);

        $pendingbycourse = [];
        $pendingtotal = 0;
        foreach ($pending as $p) {
            $pendingbycourse[$p->course] = ($pendingbycourse[$p->course] ?? 0) + (int) $p->pending;
            $pendingtotal += (int) $p->pending;
        }
        $untakenbycourse = [];
        foreach ($untaken as $s) {
            $untakenbycourse[$s->course] = ($untakenbycourse[$s->course] ?? 0) + 1;
        }

        // Courses.
        $courses = [];
        foreach ($this->courses as $c) {
            $students = count(data::students($c->id));
            $rate = $rates[$c->id] ?? null;
            $courses[] = [
                'name' => format_string($c->fullname, true, ['context' => \context_course::instance($c->id)]),
                'shortname' => format_string($c->shortname),
                'url' => (new \moodle_url('/course/view.php', ['id' => $c->id]))->out(false),
                'sheeturl' => (new \moodle_url('/local/neuronadash/course.php', ['id' => $c->id]))->out(false),
                'participantsurl' => (new \moodle_url('/user/index.php', ['id' => $c->id]))->out(false),
                'students' => $students,
                'start' => (int) $c->startdate,
                'id' => (int) $c->id,
                'pending' => $pendingbycourse[$c->id] ?? 0,
                'haspending' => !empty($pendingbycourse[$c->id]),
                'untaken' => $untakenbycourse[$c->id] ?? 0,
                'hasuntaken' => !empty($untakenbycourse[$c->id]),
                'hasrate' => $rate !== null,
                'rate' => $rate,
                'ratetone' => $rate === null ? '' : ($rate >= 85 ? 'good' : ($rate >= 70 ? 'warn' : 'bad')),
                'hidden' => empty($c->visible),
                'inactive' => $inactive[$c->id] ?? 0,
                'hasinactive' => !empty($inactive[$c->id]),
            ];
        }

        // Courses with students first; then the most recent ones (start date, newest course on a tie).
        usort($courses, function($a, $b) {
            return [$b['students'] > 0, $b['start'], $b['id']] <=> [$a['students'] > 0, $a['start'], $a['id']];
        });
        // Four rows are shown. How many courses that is depends on the columns that fit, so there is one label per case.
        $morecourses = [];
        for ($cols = 1; $cols <= self::COURSE_MAXCOLS; $cols++) {
            $rest = count($courses) - $cols * self::COURSE_ROWS;
            if ($rest > 0) {
                $morecourses[] = ['cols' => $cols, 'rest' => $rest];
            }
        }

        // Grading queue.
        $grading = [];
        foreach ($pending as $p) {
            $course = $this->courses[$p->course];
            $grading[] = [
                'name' => format_string($p->name),
                'course' => format_string($course->shortname),
                'pending' => (int) $p->pending,
                'hasdue' => !empty($p->duedate),
                'due' => $p->duedate ? userdate($p->duedate, get_string('strftimedateshort', 'langconfig')) : '',
                'newest' => self::ago((int) $p->newest),
                'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $p->cmid, 'action' => 'grading']))->out(false),
            ];
        }

        // Only the first rows are shown; the rest sit behind a "see more" toggle.
        $moregrading = array_slice($grading, self::GRADING_VISIBLE);
        $grading = array_slice($grading, 0, self::GRADING_VISIBLE);

        $session = function($s, bool $take) {
            $course = $this->courses[$s->course];
            $url = $take
                ? new \moodle_url('/mod/attendance/take.php', ['id' => $s->cmid, 'sessionid' => $s->id, 'grouptype' => 0])
                : new \moodle_url('/mod/attendance/view.php', ['id' => $s->cmid]);
            return [
                'date' => userdate($s->sessdate, get_string('strftimedaydatetime', 'langconfig')),
                'day' => userdate($s->sessdate, '%d'),
                'month' => userdate($s->sessdate, '%b'),
                'time' => userdate($s->sessdate, get_string('strftimetime', 'langconfig')),
                'name' => format_string($s->name),
                'course' => format_string($course->shortname),
                'description' => trim(strip_tags(format_text((string) $s->description, FORMAT_HTML))),
                'url' => $url->out(false),
            ];
        };
        $untakenrows = array_map(function($s) use ($session) { return $session($s, true); }, array_values($untaken));
        $upcomingrows = array_map(function($s) use ($session) { return $session($s, false); }, array_values($upcoming));

        $calendar = $this->calendar($calmonth, $courseids);
        $showdedication = brand::enabled('enablededication');

        $kpis = [
            self::kpi('course', 'brand', count($courses), get_string('kpi_mycourses', self::C)),
            self::kpi('grade', $pendingtotal ? 'sun' : 'mint', $pendingtotal, get_string('kpi_pending', self::C)),
            self::kpi('attendance', count($untaken) ? 'coral' : 'mint', count($untaken), get_string('kpi_untaken', self::C)),
            self::kpi('calendar', 'violet', $calendar['weekcount'], get_string('kpi_eventsweek', self::C)),
        ];
        if (!$hasattendance) {
            unset($kpis[2]);
            $kpis = array_values($kpis);
        }

        return [
            'kpis' => $kpis,
            'courses' => $courses,
            'morecourses' => $morecourses,
            'hasmorecourses' => !empty($morecourses),
            'grading' => $grading,
            'moregrading' => $moregrading,
            'hasmoregrading' => !empty($moregrading),
            'moregradingcount' => count($moregrading),
            'hasgrading' => !empty($grading),
            'attendanceavailable' => $hasattendance,
            'untaken' => $untakenrows,
            'hasuntaken' => !empty($untakenrows),
            'upcoming' => $upcomingrows,
            'hasupcoming' => !empty($upcomingrows),
            'calendar' => $calendar,
            'showcalendar' => brand::enabled('enablecalendar'),
            'showdedication' => $showdedication,
            'dedication' => $showdedication ? $this->dedication($courseid, $period) : null,
        ];
    }

    /**
     * Small month calendar with the events of the user's courses.
     */
    protected function calendar(int $calmonth, array $courseids): array {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $now = usergetdate(time());
        if ($calmonth && preg_match('/^(\d{4})(\d{2})$/', (string) $calmonth, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $year = (int) $m[1];
            $month = (int) $m[2];
        } else {
            $year = (int) $now['year'];
            $month = (int) $now['mon'];
        }
        $start = make_timestamp($year, $month, 1);
        $daysinmonth = (int) date('t', gmmktime(12, 0, 0, $month, 1, $year));
        $end = make_timestamp($year, $month, $daysinmonth, 23, 59, 59);

        $allcourses = array_keys(enrol_get_users_courses($this->user->id, true, 'id'));
        $courselist = array_values(array_unique(array_merge([SITEID], $allcourses, $courseids)));
        $events = calendar_get_events($start, $end, [$this->user->id], true, $courselist, true, true);

        $byday = [];
        foreach ($events as $ev) {
            $d = usergetdate($ev->timestart);
            if ((int) $d['mon'] === $month && (int) $d['year'] === $year) {
                $byday[(int) $d['mday']][] = format_string($ev->name);
            }
        }

        // Weeks start on Monday (calendar_startwday of the site, default Monday for Spanish).
        $startwday = (int) get_user_preferences('calendar_startwday', \core_calendar\type_factory::get_calendar_instance()->get_starting_weekday());
        $first = usergetdate($start);
        $offset = ((int) $first['wday'] - $startwday + 7) % 7;
        $weekdays = [];
        $names = \core_calendar\type_factory::get_calendar_instance()->get_weekdays();
        for ($i = 0; $i < 7; $i++) {
            $weekdays[] = ['label' => \core_text::substr($names[($startwday + $i) % 7]['shortname'], 0, 2)];
        }
        $cells = [];
        for ($i = 0; $i < $offset; $i++) {
            $cells[] = ['empty' => true];
        }
        for ($day = 1; $day <= $daysinmonth; $day++) {
            $titles = $byday[$day] ?? [];
            $cells[] = [
                'empty' => false,
                'day' => $day,
                'today' => ($day === (int) $now['mday'] && $month === (int) $now['mon'] && $year === (int) $now['year']),
                'hasevents' => !empty($titles),
                'count' => count($titles),
                'title' => implode(' · ', array_slice($titles, 0, 4)),
                'url' => (new \moodle_url('/calendar/view.php', ['view' => 'day',
                    'time' => make_timestamp($year, $month, $day, 12)]))->out(false),
            ];
        }
        while (count($cells) % 7) {
            $cells[] = ['empty' => true];
        }
        $weeks = array_map(function($w) { return ['days' => $w]; }, array_chunk($cells, 7));

        // Upcoming events (next 14 days) and count for this week.
        $upcoming = calendar_get_events(time(), time() + 14 * DAYSECS, [$this->user->id], true, $courselist, true, true);
        usort($upcoming, function($a, $b) { return $a->timestart <=> $b->timestart; });
        $weekcount = 0;
        $list = [];
        foreach ($upcoming as $ev) {
            if ($ev->timestart < time() + 7 * DAYSECS) {
                $weekcount++;
            }
            if (count($list) < 5) {
                $list[] = [
                    'name' => format_string($ev->name),
                    'when' => userdate($ev->timestart, get_string('strftimedaydatetime', 'langconfig')),
                    'day' => userdate($ev->timestart, '%d'),
                    'month' => userdate($ev->timestart, '%b'),
                    'type' => $ev->modulename ?: $ev->eventtype,
                ];
            }
        }

        $prev = $month === 1 ? [$year - 1, 12] : [$year, $month - 1];
        $next = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];
        $base = new \moodle_url('/local/neuronadash/index.php');
        return [
            'monthlabel' => userdate($start, '%B %Y'),
            'weekdays' => $weekdays,
            'weeks' => $weeks,
            'prevurl' => (new \moodle_url($base, ['cal' => sprintf('%04d%02d', $prev[0], $prev[1])]))->out(false) . '#nvd-calendar',
            'nexturl' => (new \moodle_url($base, ['cal' => sprintf('%04d%02d', $next[0], $next[1])]))->out(false) . '#nvd-calendar',
            'fullurl' => (new \moodle_url('/calendar/view.php', ['view' => 'month']))->out(false),
            'upcoming' => $list,
            'hasupcoming' => !empty($list),
            'weekcount' => $weekcount,
        ];
    }

    /**
     * Dedication table for one of the teacher's courses.
     */
    public function dedication(int $courseid, int $period): array {
        global $OUTPUT;
        if (!$this->courses) {
            return ['hascourses' => false];
        }
        if (!isset($this->courses[$courseid])) {
            $courseid = (int) array_key_first($this->courses);
        }
        $period = in_array($period, [7, 30, 90, 365], true) ? $period : 30;
        $gap = max(5, (int) get_config(self::C, 'sessiongap') ?: 30) * MINSECS;
        $rows = $this->dedication_rows($courseid, $period, $gap);

        $max = 0;
        foreach ($rows as $r) {
            $max = max($max, $r['seconds']);
        }
        $total = 0;
        foreach ($rows as &$r) {
            $r['bar'] = $max ? max(2, (int) round(100 * $r['seconds'] / $max)) : 0;
            $total += $r['seconds'];
        }
        unset($r);

        $top = array_values(array_slice(array_filter($rows, function($r) { return $r['seconds'] > 0; }), 0, 10));

        // The table starts with the students seen most recently and keeps the rest behind "See more".
        usort($rows, function($a, $b) {
            return $b['lastseen'] <=> $a['lastseen'] ?: $b['seconds'] <=> $a['seconds'] ?: strcmp($a['fullname'], $b['fullname']);
        });
        foreach ($rows as $i => &$r) {
            $r['extra'] = $i >= self::DEDICATION_ROWS;
        }
        unset($r);
        $rest = max(0, count($rows) - self::DEDICATION_ROWS);

        $courseoptions = [];
        foreach ($this->courses as $c) {
            $courseoptions[] = ['id' => $c->id, 'name' => format_string($c->fullname), 'selected' => (int) $c->id === $courseid];
        }
        $periods = [];
        foreach ([7, 30, 90, 365] as $p) {
            $periods[] = ['value' => $p, 'label' => get_string('lastdays', self::C, $p), 'selected' => $p === $period];
        }
        $active = count(array_filter($rows, function($r) { return $r['seconds'] > 0; }));
        return [
            'hascourses' => true,
            'courseid' => $courseid,
            'courseoptions' => $courseoptions,
            'periods' => $periods,
            'rows' => $rows,
            'hasrows' => !empty($rows),
            'morerows' => $rest > 0,
            'rest' => $rest,
            'top' => $top,
            'hastop' => !empty($top),
            'total' => self::duration($total),
            'average' => $active ? self::duration(intdiv($total, $active)) : self::duration(0),
            'activestudents' => $active,
            'students' => count($rows),
            'gaplabel' => get_string('gapnote', self::C, (int) ($gap / MINSECS)),
            'formurl' => (new \moodle_url('/local/neuronadash/index.php'))->out(false),
            'csvurl' => (new \moodle_url('/local/neuronadash/index.php',
                ['course' => $courseid, 'period' => $period, 'download' => 'csv', 'sesskey' => sesskey()]))->out(false),
        ];
    }

    /**
     * Dedication rows (sorted by time spent, descending).
     */
    public function dedication_rows(int $courseid, int $period, int $gap): array {
        $data = data::dedication($courseid, time() - $period * DAYSECS, $gap);
        if (!$data) {
            return [];
        }
        $fields = 'u.id, u.picture, u.imagealt, u.email, ' . implode(', ', array_map(function($f) {
            return 'u.' . $f;
        }, \core_user\fields::get_name_fields()));
        $students = data::students($courseid, $fields);
        $lastaccess = data::course_last_access($courseid);
        $rows = [];
        foreach ($data as $uid => $d) {
            if (!isset($students[$uid])) {
                continue;
            }
            $u = $students[$uid];
            $la = (int) ($lastaccess[$uid] ?? 0);
            $rows[] = [
                'id' => $uid,
                'fullname' => fullname($u),
                'picture' => self::picture($u, 35),
                'profileurl' => (new \moodle_url('/local/neuronadash/activity.php',
                    ['userid' => $uid, 'course' => $courseid]))->out(false),
                'seconds' => $d['total'],
                'time' => self::duration($d['total']),
                'sessions' => $d['sessions'],
                'average' => $d['sessions'] ? self::duration(intdiv($d['total'], $d['sessions'])) : '-',
                'lastaccess' => $la ? self::ago($la) : get_string('never'),
                'lastseen' => $la,
                'inactive' => !$d['total'],
            ];
        }
        usort($rows, function($a, $b) { return $b['seconds'] <=> $a['seconds'] ?: strcmp($a['fullname'], $b['fullname']); });
        return $rows;
    }
}
