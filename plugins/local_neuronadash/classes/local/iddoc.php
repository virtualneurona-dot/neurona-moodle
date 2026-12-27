<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Identity document of the users. It is kept in Moodle's own "ID number" field, the one the certificates read.
 */
class iddoc {

    const C = 'local_neuronadash';

    /** Ecuadorian identity card: 10 digits, province 01-24 or 30, third digit 0-5 and check digit (modulus 10). */
    public static function valid_cedula(string $n): bool {
        if (!preg_match('/^\d{10}$/', $n)) {
            return false;
        }
        $province = (int) substr($n, 0, 2);
        if (($province < 1 || $province > 24) && $province !== 30) {
            return false;
        }
        if ((int) $n[2] > 5) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $d = (int) $n[$i] * ($i % 2 ? 1 : 2);
            $sum += $d > 9 ? $d - 9 : $d;
        }
        return (10 - $sum % 10) % 10 === (int) $n[9];
    }

    /**
     * Clean and check a document.
     *
     * @param string $type 'cedula' or 'other' (passport or a foreign document)
     * @return string the value to store
     * @throws \moodle_exception with a message for the person
     */
    public static function check(string $type, string $value, int $userid = 0): string {
        global $DB;
        $value = \core_text::strtoupper(preg_replace('/[\s.\-]+/', '', $value));
        if ($type === 'other') {
            if (!preg_match('/^[A-Z0-9]{5,20}$/', $value)) {
                throw new \moodle_exception('err_passport', self::C);
            }
        } else if (!self::valid_cedula($value)) {
            throw new \moodle_exception('err_cedula', self::C);
        }
        if ($DB->record_exists_select('user', 'idnumber = :n AND deleted = 0 AND id <> :id', ['n' => $value, 'id' => $userid])) {
            throw new \moodle_exception('err_idtaken', self::C);
        }
        return $value;
    }

    /** Whether the site asks for the document at login. Off until somebody turns it on. */
    public static function required(): bool {
        return (bool) get_config(self::C, 'requireid');
    }

    /** Turns the request on or off and leaves a trace in Moodle's configuration changes report. */
    public static function set_required(bool $on): void {
        $old = self::required();
        if ($old !== $on) {
            set_config('requireid', (int) $on, self::C);
            add_to_config_log('requireid', (string) (int) $old, (string) (int) $on, self::C);
        }
    }

    /** Active accounts that would be asked for the document (site administrators are not). */
    public static function missing(): int {
        global $CFG, $DB;
        [$sql, $params] = $DB->get_in_or_equal(array_map('intval', explode(',', $CFG->siteadmins . ',' . $CFG->siteguest)), SQL_PARAMS_NAMED, 'a', false);
        return $DB->count_records_select('user', "deleted = 0 AND suspended = 0 AND confirmed = 1 AND idnumber = '' AND id $sql", $params);
    }

    /**
     * Whether the current user must be asked for the document now.
     */
    public static function pending(): bool {
        global $USER;
        return self::required() && isloggedin() && !isguestuser() && !is_siteadmin()
            && !\core\session\manager::is_loggedinas() && trim((string) ($USER->idnumber ?? '')) === '';
    }

    /**
     * Store the document of the current user.
     */
    public static function save_own(string $type, string $value): void {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/user/lib.php');
        $value = self::check($type, $value, (int) $USER->id);
        user_update_user((object) ['id' => $USER->id, 'idnumber' => $value], false, true);
        $USER->idnumber = $value;
    }
}
