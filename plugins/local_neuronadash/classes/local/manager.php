<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Management actions of the dashboard: create users, enrol / suspend, duplicate courses.
 * Everything goes through Moodle's own APIs, so events, logs and permissions behave as in core.
 *
 * @package    local_neuronadash
 */
class manager {

    /** Component string file. */
    const C = 'local_neuronadash';

    /**
     * Courses of the platform for drop-downs (id => name), sorted by name.
     */
    public static function courses(): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records_select('course', 'id <> :s', ['s' => SITEID], 'fullname', 'id, fullname, shortname') as $c) {
            $out[(int) $c->id] = format_string($c->fullname, true, ['context' => \context_course::instance($c->id)])
                . ' (' . s($c->shortname) . ')';
        }
        return $out;
    }

    /**
     * Roles that can be given inside a course (id => name). Student first.
     */
    public static function roles(): array {
        global $DB;
        $ids = get_roles_for_contextlevels(CONTEXT_COURSE);
        if (!$ids) {
            return [];
        }
        $names = role_get_names(\context_system::instance(), ROLENAME_ORIGINAL);
        $out = [];
        foreach ($names as $r) {
            if (in_array($r->id, $ids)) {
                $out[(int) $r->id] = $r->localname;
            }
        }
        $student = $DB->get_field('role', 'id', ['shortname' => 'student']);
        if ($student && isset($out[$student])) {
            $out = [(int) $student => $out[$student]] + $out;
        }
        return $out;
    }

    /**
     * The student role: the only one given from "Manage users".
     */
    public static function student_role(): int {
        global $DB;
        $roles = self::roles();
        $id = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        if (isset($roles[$id])) {
            return $id;
        }
        foreach (get_archetype_roles('student') as $r) {
            if (isset($roles[(int) $r->id])) {
                return (int) $r->id;
            }
        }
        throw new \moodle_exception('err_role', self::C);
    }

    /**
     * Enrol one user as a student in several courses. All the courses are checked before the first change.
     *
     * @param int[] $courseids
     * @return array [enrolled, reactivated, already]
     */
    public static function enrol_student(int $userid, array $courseids): array {
        $roleid = self::student_role();
        $courseids = array_unique(array_filter(array_map('intval', $courseids)));
        if (!$courseids) {
            throw new \moodle_exception('err_nocourse', self::C);
        }
        foreach ($courseids as $cid) {
            self::check_enrol_target($cid, $roleid);
        }
        $count = ['enrolled' => 0, 'reactivated' => 0, 'already' => 0];
        foreach ($courseids as $cid) {
            $count[self::enrol($userid, $cid, $roleid)]++;
        }
        return $count;
    }

    /**
     * Categories where the current user may create courses (id => name).
     */
    public static function categories(): array {
        return \core_course_category::make_categories_list('moodle/course:create');
    }

    /**
     * Create a user and, optionally, enrol it in one course.
     *
     * @param array $in firstname, lastname, email, username, password, forcechange, sendmail, courseid, roleid
     * @return array [userid, username, password, enrolled(bool), mailed(bool)]
     * @throws \moodle_exception with a human message in ->a when the data is not valid
     */
    public static function create_user(array $in): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');
        require_capability('moodle/user:create', \context_system::instance());

        $first = trim($in['firstname']);
        $last = trim($in['lastname']);
        $email = trim(\core_text::strtolower($in['email']));
        $username = trim(\core_text::strtolower($in['username'])) ?: $email;
        $password = (string) $in['password'];
        if ($first === '' || $last === '') {
            throw new \moodle_exception('err_names', self::C);
        }
        if (!validate_email($email)) {
            throw new \moodle_exception('err_email', self::C);
        }
        if (!$CFG->allowaccountssameemail &&
                $DB->record_exists_select('user', 'LOWER(email) = :e AND deleted = 0', ['e' => $email])) {
            throw new \moodle_exception('err_emailtaken', self::C);
        }
        if ($username !== \core_user::clean_field($username, 'username') || preg_match('/\s/', $username)) {
            throw new \moodle_exception('err_username', self::C);
        }
        if ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
            throw new \moodle_exception('err_usernametaken', self::C);
        }
        if ($password === '') {
            $password = generate_password(10);
        }
        $user = (object) [
            'username' => $username, 'firstname' => $first, 'lastname' => $last, 'email' => $email, 'idnumber' => '',
            'password' => $password, 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
            'lang' => $CFG->lang, 'timecreated' => time(), 'timemodified' => time(),
        ];
        $errmsg = '';
        if (!check_password_policy($password, $errmsg, $user)) {
            throw new \moodle_exception('err_password', self::C, '',
                trim(strip_tags(str_replace('</div>', ' ', $errmsg))));
        }
        $idnumber = trim((string) ($in['idnumber'] ?? ''));
        if ($idnumber !== '') {
            $idnumber = iddoc::check((string) ($in['doctype'] ?? 'cedula'), $idnumber);
        }
        $courseid = (int) $in['courseid'];
        $roleid = (int) $in['roleid'];
        if ($courseid) {
            self::check_enrol_target($courseid, $roleid);
        }

        $user->idnumber = $idnumber;
        $userid = user_create_user($user, true, true);
        if (!empty($in['forcechange'])) {
            set_user_preference('auth_forcepasswordchange', 1, $userid);
        }
        $enrolled = false;
        if ($courseid) {
            $enrolled = self::enrol($userid, $courseid, $roleid) !== 'already';
        }
        $mailed = false;
        if (!empty($in['sendmail'])) {
            $mailed = self::send_credentials($userid, $password);
        }
        return ['userid' => $userid, 'username' => $username, 'password' => $password,
            'enrolled' => $enrolled, 'mailed' => $mailed];
    }

    /**
     * Send the welcome e-mail with the credentials.
     */
    protected static function send_credentials(int $userid, string $password): bool {
        global $CFG;
        $user = \core_user::get_user($userid);
        $a = (object) [
            'name' => fullname($user), 'site' => format_string(get_site()->fullname),
            'url' => $CFG->wwwroot . '/login/index.php', 'username' => $user->username, 'password' => $password,
        ];
        $subject = get_string('mail_subject', self::C, $a);
        $text = get_string('mail_body', self::C, $a);
        return (bool) email_to_user($user, \core_user::get_support_user(), $subject, $text);
    }

    /**
     * Course and role must exist and the manager must be allowed to enrol there.
     */
    protected static function check_enrol_target(int $courseid, int $roleid): void {
        global $DB;
        if (!$DB->record_exists_select('course', 'id = :id AND id <> :s', ['id' => $courseid, 's' => SITEID])) {
            throw new \moodle_exception('invalidcourseid');
        }
        if (!array_key_exists($roleid, self::roles())) {
            throw new \moodle_exception('err_role', self::C);
        }
        require_capability('enrol/manual:enrol', \context_course::instance($courseid));
    }

    /**
     * Enrol a user manually.
     *
     * @return string 'enrolled' | 'reactivated' | 'already'
     */
    public static function enrol(int $userid, int $courseid, int $roleid): string {
        global $DB;
        self::check_enrol_target($courseid, $roleid);
        $plugin = enrol_get_plugin('manual');
        if (!$plugin || !enrol_is_enabled('manual')) {
            throw new \moodle_exception('err_manualoff', self::C);
        }
        $course = get_course($courseid);
        $context = \context_course::instance($courseid);
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MULTIPLE);
        if (!$instance) {
            $plugin->add_default_instance($course);
            $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
        }
        if ($instance->status != ENROL_INSTANCE_ENABLED) {
            throw new \moodle_exception('err_instanceoff', self::C, '', format_string($course->shortname));
        }
        $ue = $DB->get_record('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
        if ($ue && $ue->status == ENROL_USER_SUSPENDED) {
            $plugin->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE, 0, 0);
            return 'reactivated';
        }
        if (is_enrolled($context, $userid, '', true)) {
            return 'already';
        }
        $plugin->enrol_user($instance, $userid, $roleid, 0, 0, ENROL_USER_ACTIVE);
        return 'enrolled';
    }

    /**
     * Suspend or reactivate one enrolment.
     *
     * @return string the course short name
     */
    public static function set_suspended(int $ueid, bool $suspend): string {
        global $DB;
        $ue = $DB->get_record('user_enrolments', ['id' => $ueid], '*', MUST_EXIST);
        $instance = $DB->get_record('enrol', ['id' => $ue->enrolid], '*', MUST_EXIST);
        $plugin = enrol_get_plugin($instance->enrol);
        $context = \context_course::instance($instance->courseid);
        if (!$plugin || !$plugin->allow_manage($instance) || !has_capability('enrol/' . $instance->enrol . ':manage', $context)) {
            throw new \moodle_exception('err_cantmanage', self::C);
        }
        if ($suspend) {
            $plugin->update_user_enrol($instance, $ue->userid, ENROL_USER_SUSPENDED);
        } else {
            $expired = $ue->timeend && $ue->timeend < time();
            $plugin->update_user_enrol($instance, $ue->userid, ENROL_USER_ACTIVE, null, $expired ? 0 : null);
        }
        return format_string($DB->get_field('course', 'shortname', ['id' => $instance->courseid]));
    }

    /**
     * Users for the enrolment tab, with their enrolments.
     *
     * @return array [total, rows]
     */
    public static function users(string $q, int $courseid, int $page, int $perpage): array {
        global $DB, $CFG;
        $where = ['u.deleted = 0', 'u.id <> :guest'];
        $params = ['guest' => (int) $CFG->siteguest];
        $q = trim($q);
        if ($q !== '') {
            $like = [];
            foreach (['firstname', 'lastname', 'email', 'username', 'idnumber'] as $i => $f) {
                $like[] = $DB->sql_like("u.$f", ":q$i", false, false);
                $params["q$i"] = '%' . $DB->sql_like_escape($q) . '%';
            }
            $like[] = $DB->sql_like($DB->sql_concat('u.firstname', "' '", 'u.lastname'), ':qfull', false, false);
            $params['qfull'] = '%' . $DB->sql_like_escape($q) . '%';
            $where[] = '(' . implode(' OR ', $like) . ')';
        }
        if ($courseid) {
            $where[] = 'EXISTS (SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                 WHERE ue.userid = u.id AND e.courseid = :fcourse)';
            $params['fcourse'] = $courseid;
        }
        $w = implode(' AND ', $where);
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {user} u WHERE $w", $params);
        $names = implode(', ', array_map(function($f) {
            return 'u.' . $f;
        }, \core_user\fields::get_name_fields()));
        $users = $DB->get_records_sql(
            "SELECT u.id, u.username, u.email, u.idnumber, u.suspended, $names FROM {user} u WHERE $w
              ORDER BY u.lastname, u.firstname, u.id", $params, $page * $perpage, $perpage);
        $enrols = [];
        if ($users) {
            [$in, $ip] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED, 'u');
            $ip['site'] = SITEID;
            $recs = $DB->get_records_sql(
                "SELECT ue.id, ue.userid, ue.status, ue.timeend, ue.enrolid, e.enrol, e.status AS estatus, e.courseid,
                        c.shortname, c.fullname
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                   JOIN {course} c ON c.id = e.courseid
                  WHERE ue.userid $in AND c.id <> :site
               ORDER BY c.fullname", $ip);
            $instances = [];
            foreach ($recs as $r) {
                $instances[$r->enrolid] = $instances[$r->enrolid] ?? $DB->get_record('enrol', ['id' => $r->enrolid]);
                $plugin = enrol_get_plugin($r->enrol);
                $ctx = \context_course::instance($r->courseid);
                $manageable = $plugin && $plugin->allow_manage($instances[$r->enrolid])
                    && has_capability('enrol/' . $r->enrol . ':manage', $ctx);
                if ($r->status == ENROL_USER_SUSPENDED) {
                    $state = 'suspended';
                } else if ($r->estatus != ENROL_INSTANCE_ENABLED) {
                    $state = 'disabled';
                } else if ($r->timeend && $r->timeend < time()) {
                    $state = 'expired';
                } else {
                    $state = 'active';
                }
                $enrols[$r->userid][] = [
                    'ueid' => (int) $r->id,
                    'courseid' => (int) $r->courseid,
                    'name' => format_string($r->shortname),
                    'title' => format_string($r->fullname, true, ['context' => $ctx]) . ' · ' . ($plugin ? $plugin->get_instance_name($instances[$r->enrolid]) : $r->enrol),
                    'state' => $state,
                    'statelabel' => get_string('state_' . $state, self::C),
                    'canmanage' => $manageable,
                    'cansuspend' => $manageable && $r->status != ENROL_USER_SUSPENDED,
                    'canreactivate' => $manageable && $r->status == ENROL_USER_SUSPENDED,
                    'isfilter' => (int) $r->courseid === $courseid,
                    $state => true,
                ];
            }
        }
        $canedit = has_capability('moodle/user:update', \context_system::instance());
        $rows = [];
        foreach ($users as $u) {
            $fn = fullname($u);
            $rows[] = [
                'id' => (int) $u->id,
                'fullname' => $fn,
                'initials' => \core_text::strtoupper(\core_text::substr($u->firstname, 0, 1) . \core_text::substr($u->lastname, 0, 1)),
                'email' => $u->email,
                'username' => $u->username,
                'idnumber' => $u->idnumber,
                'noid' => trim((string) $u->idnumber) === '',
                'editurl' => $canedit ? (new \moodle_url('/user/editadvanced.php', ['id' => $u->id]))->out(false) : '',
                'suspended' => (bool) $u->suspended,
                'enrols' => $enrols[$u->id] ?? [],
                'hasenrols' => !empty($enrols[$u->id]),
                'activecourses' => implode(',', array_unique(array_column(array_filter($enrols[$u->id] ?? [], function($e) {
                    return $e['state'] === 'active';
                }), 'courseid'))),
            ];
        }
        return [$total, $rows];
    }

    /**
     * Duplicate a course: content and activities, without users, enrolments or user data.
     *
     * @return \stdClass new course (id, shortname)
     */
    public static function duplicate(int $sourceid, string $fullname, string $shortname, int $categoryid, bool $visible): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/externallib.php');
        $fullname = trim($fullname);
        $shortname = trim($shortname);
        if (!$DB->record_exists_select('course', 'id = :id AND id <> :s', ['id' => $sourceid, 's' => SITEID])) {
            throw new \moodle_exception('invalidcourseid');
        }
        if ($fullname === '' || $shortname === '') {
            throw new \moodle_exception('err_dupnames', self::C);
        }
        if ($DB->record_exists_select('course', $DB->sql_equal('shortname', ':sn', false), ['sn' => $shortname])) {
            throw new \moodle_exception('err_shortnametaken', self::C, '', s($shortname));
        }
        if (!array_key_exists($categoryid, self::categories())) {
            throw new \moodle_exception('err_category', self::C);
        }
        \core_php_time_limit::raise(0);
        raise_memory_limit(MEMORY_EXTRA);
        $options = [];
        foreach (['activities' => 1, 'blocks' => 1, 'filters' => 1, 'users' => 0, 'role_assignments' => 0,
                'comments' => 0, 'userscompletion' => 0, 'logs' => 0, 'grade_histories' => 0] as $name => $value) {
            $options[] = ['name' => $name, 'value' => $value];
        }
        $res = \core_course_external::duplicate_course($sourceid, $fullname, $shortname, $categoryid, $visible ? 1 : 0, $options);
        return (object) $res;
    }
}
