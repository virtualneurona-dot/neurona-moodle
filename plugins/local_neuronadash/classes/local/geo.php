<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Approximate location of IP addresses, always looked up locally (IPs are never sent to external services):
 * 1. the GeoLite2 City database configured in Moodle ($CFG->geoip2file), when present;
 * 2. otherwise the free DB-IP City Lite database that this plugin downloads automatically every month.
 */
class geo {

    /** @var \GeoIp2\Database\Reader|null */
    protected static $reader = null;

    /**
     * 'geolite2', 'dbip' or '' when no database is available yet.
     */
    public static function source(): string {
        global $CFG;
        if (!empty($CFG->geoip2file) && is_readable($CFG->geoip2file)) {
            return 'geolite2';
        }
        if (is_readable(geodb::path())) {
            return 'dbip';
        }
        return '';
    }

    public static function available(): bool {
        return self::source() !== '';
    }

    /**
     * Whether the DB-IP attribution (required by its CC BY 4.0 licence) must be shown.
     */
    public static function needs_credit(): bool {
        return get_config('local_neuronadash', 'showlocation') && self::source() === 'dbip';
    }

    /**
     * Message explaining why there are no locations yet ('' when everything is fine).
     */
    public static function notice(): string {
        $c = 'local_neuronadash';
        if (!get_config($c, 'showlocation') || self::available()) {
            return '';
        }
        if (!geodb::enabled()) {
            return get_string('geomissing', $c);
        }
        $error = get_config($c, 'geodberror');
        return $error ? get_string('geodb_failed', $c) : get_string('geodb_pending', $c);
    }

    /**
     * "City, Country" for a public IP, a "local network" label for private ones, or '' when unknown.
     */
    public static function locate(?string $ip): string {
        global $CFG;
        $ip = trim((string) $ip);
        if ($ip === '' || !get_config('local_neuronadash', 'showlocation')) {
            return '';
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return '';
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return get_string('localnetwork', 'local_neuronadash');
        }
        $source = self::source();
        if ($source === '') {
            return '';
        }
        $lang = current_language();
        $cache = \cache::make('local_neuronadash', 'iplocation');
        $key = md5($source . '|' . $lang . '|' . $ip);
        $hit = $cache->get($key);
        if ($hit !== false) {
            return $hit;
        }
        $label = '';
        try {
            if ($source === 'dbip') {
                $label = self::locate_dbip($ip, $lang);
            } else {
                require_once($CFG->dirroot . '/iplookup/lib.php');
                $info = iplookup_find_location($ip);
                if (empty($info['error'])) {
                    $label = implode(', ', array_filter([self::fix_encoding((string) ($info['city'] ?? '')),
                        self::fix_encoding((string) ($info['country'] ?? ''))]));
                }
            }
        } catch (\Throwable $e) {
            $label = '';
        }
        $cache->set($key, $label);
        return $label;
    }

    protected static function locate_dbip(string $ip, string $lang): string {
        if (self::$reader === null) {
            $locales = array_values(array_unique([substr($lang, 0, 2), 'en']));
            self::$reader = new \GeoIp2\Database\Reader(geodb::path(), $locales);
        }
        try {
            $record = self::$reader->city($ip);
        } catch (\GeoIp2\Exception\AddressNotFoundException $e) {
            return '';
        }
        return implode(', ', array_filter([trim((string) $record->city->name), trim((string) $record->country->name)]));
    }

    /**
     * Moodle's iplookup converts GeoLite2 names from ISO-8859-1 to UTF-8 although they are already UTF-8
     * ("LinkÃ¶ping"). Reverse that double encoding when it happened; leave correct text untouched.
     */
    public static function fix_encoding(string $text): string {
        $text = trim($text);
        if ($text === '' || !preg_match('/[\x{00C2}-\x{00C3}][\x{0080}-\x{00BF}]/u', $text)) {
            return $text;
        }
        $back = \core_text::convert($text, 'utf-8', 'iso-8859-1');
        return ($back !== '' && mb_check_encoding($back, 'UTF-8')) ? $back : $text;
    }
}
