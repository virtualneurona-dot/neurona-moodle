<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Keeps a local copy of the free "DB-IP City Lite" database (CC BY 4.0, https://db-ip.com), so the dashboard can
 * show approximate locations without any manual upload and without sending IPs to external services.
 */
class geodb {

    const C = 'local_neuronadash';
    const DEFAULT_URL = 'https://download.db-ip.com/free/';

    public static function path(): string {
        global $CFG;
        return $CFG->dataroot . '/local_neuronadash/dbip-city-lite.mmdb';
    }

    public static function enabled(): bool {
        $value = get_config(self::C, 'autogeodb');
        return $value === false || (bool) $value; // Enabled by default.
    }

    /**
     * Downloads this month's database (or last month's, if this one is not published yet) and installs it.
     *
     * @param bool $force download even if the installed copy is already from this month
     * @return bool true when an up-to-date database is installed
     */
    public static function update(bool $force = false): bool {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        if (!self::enabled()) {
            return false;
        }
        $dir = make_writable_directory(dirname(self::path()));
        $base = get_config(self::C, 'geodburl') ?: self::DEFAULT_URL;
        $errors = [];
        foreach ([0, 1] as $monthsback) {
            $month = date('Y-m', strtotime("first day of -$monthsback month"));
            if (!$force && get_config(self::C, 'geodbmonth') === $month && is_readable(self::path())) {
                return true;
            }
            $url = $base . 'dbip-city-lite-' . $month . '.mmdb.gz';
            $gz = $dir . '/download.mmdb.gz';
            $tmp = $dir . '/download.mmdb';
            @unlink($gz);
            @unlink($tmp);
            $curl = new \curl();
            $curl->download_one($url, null, ['filepath' => $gz, 'timeout' => 900, 'followlocation' => true]);
            $info = $curl->get_info();
            $code = (int) ($info['http_code'] ?? 0);
            if ($curl->get_errno() || $code !== 200 || !is_file($gz) || filesize($gz) < 100) {
                $errors[] = $month . ': ' . ($curl->error ?: 'HTTP ' . $code);
                @unlink($gz);
                continue;
            }
            try {
                self::gunzip($gz, $tmp);
                $reader = new \GeoIp2\Database\Reader($tmp);
                $type = (string) $reader->metadata()->databaseType;
                $reader->close();
                if (stripos($type, 'city') === false) {
                    throw new \moodle_exception('generalexceptionmessage', 'error', '', 'Unexpected database type ' . $type);
                }
                if (!@rename($tmp, self::path())) {
                    throw new \moodle_exception('generalexceptionmessage', 'error', '', 'Cannot write ' . self::path());
                }
            } catch (\Throwable $e) {
                $errors[] = $month . ': ' . $e->getMessage();
                @unlink($tmp);
                @unlink($gz);
                continue;
            }
            @unlink($gz);
            set_config('geodbmonth', $month, self::C);
            set_config('geodbtime', time(), self::C);
            set_config('geodberror', '', self::C);
            \cache::make(self::C, 'iplocation')->purge();
            return true;
        }
        set_config('geodberror', implode(' | ', $errors), self::C);
        return false;
    }

    protected static function gunzip(string $from, string $to): void {
        $in = gzopen($from, 'rb');
        $out = fopen($to, 'wb');
        if (!$in || !$out) {
            throw new \moodle_exception('generalexceptionmessage', 'error', '', 'Cannot decompress the database');
        }
        while (!gzeof($in)) {
            fwrite($out, gzread($in, 1024 * 1024));
        }
        gzclose($in);
        fclose($out);
    }

    /**
     * Human readable status for the settings page.
     */
    public static function status(): string {
        $c = self::C;
        if (!self::enabled()) {
            return get_string('geodb_status_off', $c);
        }
        $month = get_config($c, 'geodbmonth');
        $error = get_config($c, 'geodberror');
        if ($month && is_readable(self::path())) {
            $text = get_string('geodb_status_ok', $c, ['month' => $month,
                'size' => display_size(filesize(self::path())),
                'time' => userdate((int) get_config($c, 'geodbtime'))]);
        } else {
            $text = get_string('geodb_status_pending', $c);
        }
        if ($error) {
            $text .= ' ' . get_string('geodb_status_error', $c, s($error));
        }
        return $text;
    }
}
