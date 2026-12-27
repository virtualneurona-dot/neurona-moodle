<?php
namespace local_neuronacert\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Rules and storage of the certificates.
 */
class issuer {

    const C = 'local_neuronacert';
    const TABLE = 'local_neuronacert_issue';

    // ---- course settings -------------------------------------------------------------------------

    public static function config(int $courseid): \stdClass {
        global $DB;
        $c = $DB->get_record('local_neuronacert_course', ['courseid' => $courseid]);
        if (!$c) {
            $c = (object) ['id' => 0, 'courseid' => $courseid, 'tplid' => (int) array_key_first(template::options()), 'hours' => 0,
                'certname' => '', 'modality' => get_string('virtual', self::C), 'city' => '', 'approach' => '',
                'datemode' => 'student', 'startdate' => 0, 'enddate' => 0, 'auto' => 0, 'mingrade' => 70, 'inclusive' => 0];
        }
        return $c;
    }

    public static function save_config(\stdClass $c): void {
        global $DB;
        $old = $DB->get_field('local_neuronacert_course', 'id', ['courseid' => $c->courseid]);
        if ($old) {
            $c->id = $old;
            $DB->update_record('local_neuronacert_course', $c);
        } else {
            unset($c->id);
            $DB->insert_record('local_neuronacert_course', $c);
        }
    }

    /** Hours of a course: its own, or the default of the template. */
    public static function hours(\stdClass $config): int {
        return (int) $config->hours ?: ($config->tplid ? (int) template::get($config->tplid)->hours : 0);
    }

    // ---- student data -----------------------------------------------------------------------------

    /** ID number (cedula): the user field chosen in the settings. */
    public static function idnumber(\stdClass $user): string {
        global $DB;
        $field = get_config(self::C, 'idfield') ?: 'idnumber';
        if (strpos($field, 'profile_') === 0) {
            $value = $DB->get_field_sql("SELECT d.data FROM {user_info_data} d JOIN {user_info_field} f ON f.id = d.fieldid
                WHERE d.userid = ? AND f.shortname = ?", [$user->id, substr($field, 8)]);
            return trim((string) $value);
        }
        return trim((string) ($user->$field ?? ''));
    }

    /** Final grade of the course as a percentage, or null. */
    public static function grade(int $userid, int $courseid): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $item = \grade_item::fetch_course_item($courseid);
        $g = $item ? \grade_grade::fetch(['itemid' => $item->id, 'userid' => $userid]) : false;
        if (!$g || $g->finalgrade === null || $item->grademax <= $item->grademin) {
            return null;
        }
        return round(100 * ($g->finalgrade - $item->grademin) / ($item->grademax - $item->grademin), 2);
    }

    /**
     * What a student still needs for the automatic certificate.
     *
     * @return array [met, reason string key, completion time, grade]
     */
    public static function check(\stdClass $user, \stdClass $config): array {
        global $DB;
        $done = (int) $DB->get_field('course_completions', 'timecompleted', ['userid' => $user->id, 'course' => $config->courseid]);
        $grade = self::grade($user->id, $config->courseid);
        $min = (float) $config->mingrade;
        $reason = '';
        if (!$done) {
            $reason = 'need_completion';
        } else if ($grade === null) {
            $reason = 'need_grade';
        } else if ($config->inclusive ? $grade < $min : $grade <= $min) {
            $reason = 'need_mingrade';
        } else if (self::idnumber($user) === '') {
            $reason = 'need_id';
        }
        return [$reason === '', $reason, $done, $grade];
    }

    /** Whether Moodle can tell when this course is completed. */
    public static function completion_ready(int $courseid): bool {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $info = new \completion_info(get_course($courseid));
        return $info->is_enabled() && $info->has_criteria();
    }

    // ---- issuing ----------------------------------------------------------------------------------

    /** Own certificate of the student in the course (also when it was revoked). */
    public static function current(int $userid, int $courseid): ?\stdClass {
        global $DB;
        $r = $DB->get_records(self::TABLE, ['userid' => $userid, 'courseid' => $courseid, 'kind' => 'own'], 'id DESC', '*', 0, 1);
        return $r ? reset($r) : null;
    }

    public static function auto(int $userid, int $courseid): bool {
        global $DB;
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'suspended' => 0]);
        $config = self::config($courseid);
        if (!$user || !$config->id || !$config->auto || self::current($userid, $courseid)
                || !is_enrolled(\context_course::instance($courseid), $user, 'moodle/course:isincompletionreports', false)
                || !self::check($user, $config)[0]) {
            return false;
        }
        return (bool) self::issue($user, $config, 0, true);
    }

    /**
     * Issues an own certificate, or renews the existing one keeping its code.
     */
    public static function issue(\stdClass $user, \stdClass $config, int $hours = 0, bool $auto = false): ?\stdClass {
        global $DB, $USER;
        if (!$config->tplid) {
            throw new \moodle_exception('err_notemplate', self::C);
        }
        $lock = \core\lock\lock_config::get_lock_factory(self::C)->get_lock($user->id . '_' . $config->courseid, 20);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $old = self::current($user->id, $config->courseid);
            if ($old && $auto) {
                return null;
            }
            $now = time();
            $rec = $old ?: (object) ['userid' => $user->id, 'courseid' => $config->courseid, 'kind' => 'own',
                'code' => self::new_code(), 'number' => '', 'timecreated' => $now];
            $rec->hours = $hours ?: self::hours($config);
            $rec->auto = (int) $auto;
            $rec->issuedby = $auto ? 0 : $USER->id;
            $rec->revoked = 0;
            $rec->timemodified = $now;
            $values = self::values($user, $config, $rec);
            $rec->data = json_encode($values);
            // The PDF is drawn first: if it fails, nothing is recorded.
            $pdf = pdf::render(template::get($config->tplid), $values, self::verify_url($rec->code));
            $transaction = $DB->start_delegated_transaction();
            if ($old) {
                $DB->update_record(self::TABLE, $rec);
            } else {
                $rec->id = $DB->insert_record(self::TABLE, $rec);
            }
            self::store($rec, $pdf);
            $transaction->allow_commit();
        } finally {
            $lock->release();
        }
        self::notify($user, $rec);
        return $rec;
    }

    /** Values printed on the certificate. */
    public static function values(\stdClass $user, \stdClass $config, \stdClass $rec): array {
        global $DB, $SITE;
        $course = get_course($config->courseid);
        [, , $done, $grade] = self::check($user, $config);
        if ($config->datemode === 'course') {
            $start = (int) $config->startdate ?: (int) $course->startdate;
            $end = (int) $config->enddate ?: (int) $course->enddate;
        } else {
            $start = (int) $DB->get_field_sql("SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid WHERE ue.userid = ? AND e.courseid = ?",
                [$user->id, $config->courseid]);
            $end = $done;
        }
        $end = $end ?: $rec->timecreated;
        $start = $start ? min($start, $end) : $end;
        return [
            'nombre' => trim($user->firstname . ' ' . $user->lastname),
            'apellidos_nombres' => \core_text::strtoupper(trim($user->lastname . ' ' . $user->firstname)),
            'cedula' => self::idnumber($user),
            'curso' => trim((string) $config->certname) !== '' ? $config->certname : self::text($course->fullname, $config->courseid),
            'horas' => (string) $rec->hours, 'modalidad' => (string) $config->modality, 'enfoque' => (string) $config->approach,
            'ciudad' => (string) $config->city,
            'fecha_inicio' => self::date($start), 'fecha_fin' => self::date($end), 'fecha_emision' => self::longdate($rec->timecreated),
            'nota' => $grade === null ? '' : format_float($grade, 0) . '%',
            'centro' => self::text($SITE->fullname, SITEID), 'codigo' => $rec->code,
        ];
    }

    protected static function text(string $s, int $courseid): string {
        return html_entity_decode(format_string($s, true, ['context' => \context_course::instance($courseid)]), ENT_QUOTES, 'UTF-8');
    }

    public static function date(int $t): string {
        return userdate($t, '%d/%m/%Y', 99, false);
    }

    public static function longdate(int $t): string {
        $month = get_string('month' . (int) userdate($t, '%m', 99, false), self::C);
        return get_string('longdate', self::C, ['d' => userdate($t, '%d', 99, false), 'm' => $month, 'y' => userdate($t, '%Y', 99, false)]);
    }

    protected static function new_code(): string {
        global $DB;
        $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 12; $i++) {
                $code .= ($i && $i % 4 === 0 ? '-' : '') . $abc[random_int(0, strlen($abc) - 1)];
            }
        } while ($DB->record_exists(self::TABLE, ['code' => $code]));
        return $code;
    }

    public static function verify_url(string $code): string {
        return (new \moodle_url('/local/neuronacert/verify.php', ['code' => $code]))->out(false);
    }

    // ---- files --------------------------------------------------------------------------------------

    protected static function record(int $itemid, string $area, string $filename): array {
        return ['contextid' => SYSCONTEXTID, 'component' => self::C, 'filearea' => $area, 'itemid' => $itemid,
            'filepath' => '/', 'filename' => $filename];
    }

    protected static function store(\stdClass $rec, string $pdf): void {
        $fs = get_file_storage();
        $fs->delete_area_files(SYSCONTEXTID, self::C, 'pdf', $rec->id);
        $fs->create_file_from_string(self::record($rec->id, 'pdf', self::filename($rec)), $pdf);
    }

    public static function filename(\stdClass $rec): string {
        $user = \core_user::get_user($rec->userid);
        $name = $user ? $user->firstname . ' ' . $user->lastname : 'certificado';
        $name = preg_replace('/[^A-Za-z0-9]+/', '_', \core_text::specialtoascii($name));
        return trim('Certificado_' . $name, '_') . '_' . preg_replace('/[^A-Za-z0-9-]/', '', $rec->number ?: $rec->code) . '.pdf';
    }

    public static function file(int $id, string $area = 'pdf'): ?\stored_file {
        $files = get_file_storage()->get_area_files(SYSCONTEXTID, self::C, $area, $id, 'id DESC', false);
        return $files ? reset($files) : null;
    }

    public static function file_url(int $id, string $area = 'pdf', bool $download = false): string {
        $f = self::file($id, $area);
        return $f ? \moodle_url::make_pluginfile_url(SYSCONTEXTID, self::C, $area, $id, '/', $f->get_filename(), $download)->out(false) : '';
    }

    public static function set_revoked(int $id, bool $revoked): \stdClass {
        global $DB;
        $rec = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $rec->revoked = (int) $revoked;
        $rec->timemodified = time();
        $DB->update_record(self::TABLE, $rec);
        return $rec;
    }

    // ---- official certificates ----------------------------------------------------------------------

    /** Puts one PDF in the review list, with the student suggested from its text or its name. */
    public static function inbox_add(string $path, string $filename, int $courseid): void {
        global $DB, $USER;
        $content = file_get_contents($path);
        if (strlen($content) > 10 * 1024 * 1024 || strpos(substr($content, 0, 1024), '%PDF-') === false) {
            throw new \moodle_exception('err_pdf', self::C, '', s($filename));
        }
        $info = pdftext::certificate($content);
        if ($info['number'] === '' && preg_match('/MDT-OC-\d+/i', $filename, $m)) {
            $info['number'] = \core_text::strtoupper($m[0]);
        }
        [$userid, $by] = self::match($info, $filename, $courseid);
        $filename = clean_param($filename, PARAM_FILE) ?: 'certificado.pdf';
        $id = $DB->insert_record('local_neuronacert_inbox', (object) ['courseid' => $courseid, 'userid' => $userid,
            'filename' => \core_text::substr($filename, -250), 'number' => $info['number'], 'cedula' => $info['cedula'],
            'holder' => \core_text::substr($info['holder'], 0, 250), 'hours' => $info['hours'], 'matchedby' => $by,
            'usercreated' => $USER->id, 'timecreated' => time()]);
        get_file_storage()->create_file_from_string(self::record($id, 'inbox', $filename), $content);
    }

    /** By ID number first; by name only when exactly one student of the course fits. */
    protected static function match(array $info, string $filename, int $courseid): array {
        $digits = preg_replace('/\D/', '', $info['cedula']);
        $words = function($s) {
            return array_values(array_filter(preg_split('/[^a-z]+/', \core_text::strtolower(\core_text::specialtoascii($s))),
                fn($w) => strlen($w) > 2));
        };
        $hay = $words($info['holder'] . ' ' . $filename);
        $byname = [];
        foreach (self::students($courseid) as $u) {
            if ($digits !== '' && preg_replace('/\D/', '', self::idnumber($u)) === $digits) {
                return [(int) $u->id, 'id'];
            }
            $name = $words($u->firstname . ' ' . $u->lastname);
            if (count($name) > 1 && !array_diff($name, $hay)) {
                $byname[] = (int) $u->id;
            }
        }
        return count($byname) === 1 ? [$byname[0], 'name'] : [0, ''];
    }

    /** Hands an uploaded PDF to a student. The file is stored exactly as it came, so its electronic signatures stay valid. */
    public static function inbox_confirm(int $id, int $userid, string $number, int $hours): bool {
        global $DB, $USER;
        $in = $DB->get_record('local_neuronacert_inbox', ['id' => $id], '*', MUST_EXIST);
        $file = self::file($id, 'inbox');
        $students = self::students($in->courseid);
        if (!$file || !isset($students[$userid])) {
            throw new \moodle_exception('err_student', self::C, '', s($in->filename));
        }
        if ($number !== '' && $DB->record_exists(self::TABLE, ['kind' => 'official', 'number' => $number])) {
            throw new \moodle_exception('err_dupnumber', self::C, '', s($number));
        }
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $rec = (object) ['userid' => $userid, 'courseid' => $in->courseid, 'kind' => 'official', 'code' => self::new_code(),
            'number' => $number, 'hours' => $hours, 'data' => '', 'revoked' => 0, 'auto' => 0, 'issuedby' => $USER->id,
            'timecreated' => $now, 'timemodified' => $now];
        $rec->id = $DB->insert_record(self::TABLE, $rec);
        get_file_storage()->create_file_from_storedfile(self::record($rec->id, 'pdf', self::filename($rec)), $file);
        self::inbox_delete($id);
        $transaction->allow_commit();
        self::notify($students[$userid], $rec);
        return true;
    }

    public static function inbox_delete(int $id): void {
        global $DB;
        get_file_storage()->delete_area_files(SYSCONTEXTID, self::C, 'inbox', $id);
        $DB->delete_records('local_neuronacert_inbox', ['id' => $id]);
    }

    // ---- lists --------------------------------------------------------------------------------------

    public static function students(int $courseid): array {
        return get_enrolled_users(\context_course::instance($courseid), 'moodle/course:isincompletionreports', 0, 'u.*',
            'u.lastname, u.firstname', 0, 0, true);
    }

    /** Active certificates of a user. */
    public static function of_user(int $userid): array {
        global $DB;
        return $DB->get_records_sql("SELECT i.*, c.fullname
              FROM {" . self::TABLE . "} i LEFT JOIN {course} c ON c.id = i.courseid
             WHERE i.userid = ? AND i.revoked = 0 ORDER BY i.timecreated DESC", [$userid]);
    }

    protected static function notify(\stdClass $user, \stdClass $rec): void {
        global $DB;
        $course = (string) $DB->get_field('course', 'fullname', ['id' => $rec->courseid]);
        $url = new \moodle_url('/local/neuronacert/mine.php');
        $a = (object) ['name' => $user->firstname, 'course' => $course === '' ? '' : self::text($course, SITEID), 'url' => $url->out(false)];
        $msg = new \core\message\message();
        $msg->component = self::C;
        $msg->name = 'issued';
        $msg->userfrom = \core_user::get_noreply_user();
        $msg->userto = $user;
        $msg->subject = get_string('mail_subject', self::C, $a);
        $msg->fullmessage = get_string('mail_body', self::C, $a);
        $msg->fullmessageformat = FORMAT_PLAIN;
        $msg->fullmessagehtml = text_to_html($msg->fullmessage, false, false, true);
        $msg->smallmessage = $msg->subject;
        $msg->notification = 1;
        $msg->contexturl = $url->out(false);
        $msg->contexturlname = get_string('mycertificates', self::C);
        try {
            message_send($msg);
        } catch (\Throwable $e) {
            debugging('local_neuronacert: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
