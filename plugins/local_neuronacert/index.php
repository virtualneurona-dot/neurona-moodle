<?php
/**
 * Certificates: issue, upload official ones, settings of each course and templates (managers only).
 */
require(__DIR__ . '/../../config.php');

use local_neuronacert\local\issuer;
use local_neuronacert\local\template;
use local_neuronadash\local\brand;
use local_neuronadash\local\manager;

require_login(null, false);
$syscontext = context_system::instance();
require_capability('local/neuronacert:manage', $syscontext);

$c = 'local_neuronacert';
$tab = optional_param('tab', 'issue', PARAM_ALPHA);
if (!in_array($tab, ['issue', 'official', 'course', 'templates'], true)) {
    $tab = 'issue';
}
$courses = manager::courses();
$courseid = optional_param('course', 0, PARAM_INT);
$courseid = isset($courses[$courseid]) ? $courseid : 0;
$page = max(0, optional_param('page', 0, PARAM_INT));
$perpage = 50;
$url = new moodle_url('/local/neuronacert/index.php', ['tab' => $tab, 'course' => $courseid]);
$PAGE->set_context($syscontext);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('certificates', $c));
$PAGE->set_heading(get_string('certificates', $c));
$PAGE->add_body_class('nvd-page');

$ok = \core\output\notification::NOTIFY_SUCCESS;
$warn = \core\output\notification::NOTIFY_WARNING;
$error = '';

// ---- actions ---------------------------------------------------------------------------------------
if (data_submitted() && confirm_sesskey()) {
    $act = required_param('act', PARAM_ALPHA);
    try {
        if (in_array($act, ['issue', 'zip', 'upload', 'savecourse'], true) && !$courseid) {
            throw new moodle_exception('err_course', $c);
        }
        if ($act === 'issue' || $act === 'zip') {
            $ids = optional_param_array('users', [], PARAM_INT);
            if (!$ids) {
                throw new moodle_exception('err_nousers', $c);
            }
            $students = issuer::students($courseid);
            $ids = array_values(array_filter($ids, fn($i) => isset($students[$i])));
        }
        if ($act === 'issue') {
            core_php_time_limit::raise();
            $config = issuer::config($courseid);
            if (!$config->id) {
                throw new moodle_exception('err_notconfigured', $c);
            }
            $hours = max(0, min(99999, optional_param('hours', 0, PARAM_INT)));
            $done = 0;
            $noid = [];
            foreach ($ids as $uid) {
                if (issuer::idnumber($students[$uid]) === '') {
                    $noid[] = fullname($students[$uid]);
                    continue;
                }
                issuer::issue($students[$uid], $config, $hours);
                $done++;
            }
            redirect($url, get_string('issued_ok', $c, $done) . ($noid ? ' ' . get_string('issued_noid', $c, s(implode(', ', $noid))) : ''),
                null, $noid ? $warn : $ok);
        } else if ($act === 'zip') {
            core_php_time_limit::raise();
            [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $files = [];
            foreach ($DB->get_records_select(issuer::TABLE, "courseid = :c AND revoked = 0 AND userid $in", $params + ['c' => $courseid]) as $r) {
                if ($f = issuer::file($r->id)) {
                    $files[$f->get_filename()] = $f;
                }
            }
            if (!$files) {
                throw new moodle_exception('err_nofiles', $c);
            }
            $zip = make_request_directory() . '/certificados.zip';
            get_file_packer('application/zip')->archive_to_pathname($files, $zip);
            $short = preg_replace('/[^A-Za-z0-9_-]+/', '_', core_text::specialtoascii(get_course($courseid)->shortname));
            send_temp_file($zip, 'certificados_' . $short . '.zip');
        } else if ($act === 'revoke' || $act === 'restore') {
            issuer::set_revoked(required_param('id', PARAM_INT), $act === 'revoke');
            redirect($url, get_string($act === 'revoke' ? 'revoked_ok' : 'restored_ok', $c), null, $ok);
        } else if ($act === 'upload') {
            core_php_time_limit::raise();
            $f = $_FILES['pdfs'] ?? null;
            $added = 0;
            $bad = [];
            $add = function($path, $name) use (&$added, &$bad, $courseid) {
                try {
                    issuer::inbox_add($path, $name, $courseid);
                    $added++;
                } catch (moodle_exception $e) {
                    $bad[] = s($name);
                }
            };
            foreach ((array) ($f['name'] ?? []) as $i => $name) {
                if ($f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) {
                    if ($f['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                        $bad[] = s($name);
                    }
                    continue;
                }
                if (preg_match('/\.zip$/i', $name)) {
                    $zip = new ZipArchive();
                    if ($zip->open($f['tmp_name'][$i]) !== true) {
                        $bad[] = s($name);
                        continue;
                    }
                    $dir = make_request_directory();
                    for ($n = 0; $n < min(500, $zip->numFiles); $n++) {
                        $st = $zip->statIndex($n);
                        $base = basename(str_replace('\\', '/', $st['name']));
                        if (!preg_match('/\.pdf$/i', $base) || $base[0] === '.' || $st['size'] > 10 * 1024 * 1024) {
                            continue;
                        }
                        file_put_contents("$dir/$n.pdf", $zip->getFromIndex($n));
                        $add("$dir/$n.pdf", $base);
                        @unlink("$dir/$n.pdf");
                    }
                    $zip->close();
                } else {
                    $add($f['tmp_name'][$i], $name);
                }
            }
            if (!$added && !$bad) {
                throw new moodle_exception('err_nofile', $c);
            }
            redirect($url, get_string('uploaded_ok', $c, $added) . ($bad ? ' ' . get_string('uploaded_bad', $c, implode(', ', $bad)) : ''),
                null, $bad ? $warn : $ok);
        } else if ($act === 'confirm') {
            $users = optional_param_array('student', [], PARAM_INT);
            $numbers = optional_param_array('number', [], PARAM_TEXT);
            $hours = optional_param_array('hours', [], PARAM_INT);
            $done = 0;
            $bad = [];
            foreach ($users as $id => $uid) {
                if (!$uid) {
                    continue;
                }
                try {
                    issuer::inbox_confirm($id, $uid, trim($numbers[$id] ?? ''), max(0, (int) ($hours[$id] ?? 0)));
                    $done++;
                } catch (moodle_exception $e) {
                    $bad[] = $e->getMessage();
                }
            }
            redirect($url, get_string('confirmed_ok', $c, $done) . ($bad ? ' ' . implode(' ', $bad) : ''), null, $bad ? $warn : $ok);
        } else if ($act === 'discard') {
            issuer::inbox_delete(required_param('id', PARAM_INT));
            redirect($url, get_string('discarded_ok', $c), null, $ok);
        } else if ($act === 'savecourse') {
            $date = function($name) {
                $v = optional_param($name, '', PARAM_TEXT);
                return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $m) ? make_timestamp($m[1], $m[2], $m[3], 12) : 0;
            };
            $tplid = required_param('tplid', PARAM_INT);
            $grade = unformat_float(required_param('mingrade', PARAM_TEXT));
            if (!isset(template::options()[$tplid])) {
                throw new moodle_exception('err_notemplate', $c);
            }
            $cut = fn($n, $l) => core_text::substr(trim(optional_param($n, '', PARAM_TEXT)), 0, $l);
            issuer::save_config((object) ['courseid' => $courseid, 'tplid' => $tplid,
                'hours' => max(0, min(99999, optional_param('hours', 0, PARAM_INT))),
                'certname' => $cut('certname', 255), 'modality' => $cut('modality', 100), 'city' => $cut('city', 100),
                'approach' => $cut('approach', 150),
                'datemode' => optional_param('datemode', 'student', PARAM_ALPHA) === 'course' ? 'course' : 'student',
                'startdate' => $date('startdate'), 'enddate' => $date('enddate'),
                'auto' => optional_param('auto', 0, PARAM_BOOL), 'mingrade' => max(0, min(100, (float) $grade)),
                'inclusive' => optional_param('inclusive', 0, PARAM_BOOL)]);
            redirect($url, get_string('changessaved'), null, $ok);
        } else if ($act === 'newtemplate') {
            $name = trim(required_param('name', PARAM_TEXT)) ?: get_string('tpl_new', $c);
            $id = template::create(core_text::substr($name, 0, 250), required_param('orientation', PARAM_ALPHA));
            redirect(new moodle_url('/local/neuronacert/template.php', ['id' => $id]));
        } else if ($act === 'copytemplate') {
            template::duplicate(required_param('id', PARAM_INT));
            redirect($url, get_string('changessaved'), null, $ok);
        } else if ($act === 'deletetemplate') {
            template::delete(required_param('id', PARAM_INT));
            redirect($url, get_string('tpl_deleted', $c), null, $ok);
        }
    } catch (moodle_exception $e) {
        if ($e instanceof required_capability_exception) {
            throw $e;
        }
        $error = $e->getMessage();
    }
}

// ---- view --------------------------------------------------------------------------------------------
$opts = function(int $selected) use ($courses, $c) {
    $o = [['id' => 0, 'name' => get_string('choosecourse', $c), 'selected' => !$selected]];
    foreach ($courses as $id => $name) {
        $o[] = ['id' => $id, 'name' => $name, 'selected' => $id === $selected];
    }
    return $o;
};
$data = [
    'tabs' => array_map(fn($t) => ['name' => get_string('tab_' . $t, $c), 'active' => $t === $tab,
        'url' => (new moodle_url($url, ['tab' => $t]))->out(false)], ['issue', 'official', 'course', 'templates']),
    'backurl' => (new moodle_url('/local/neuronadash/index.php'))->out(false),
    'action' => $url->out(false), 'sesskey' => sesskey(), 'tab' => $tab, 'courseid' => $courseid,
    'haserror' => $error !== '', 'error' => $error, 'is' . $tab => true, 'needscourse' => $tab !== 'templates',
    'courseoptions' => $opts($courseid), 'hascourse' => $courseid > 0,
] + brand::context();

if ($courseid && $tab !== 'templates') {
    $config = issuer::config($courseid);
    $data['configured'] = (bool) $config->id;
    $data['courseurl'] = (new moodle_url($url, ['tab' => 'course']))->out(false);
    $hours = issuer::hours($config);
    $pct = format_float((float) $config->mingrade, 2, true, true);
    if ($tab === 'issue') {
        $students = issuer::students($courseid);
        $total = count($students);
        $certs = [];
        foreach ($DB->get_records(issuer::TABLE, ['courseid' => $courseid], 'id') as $r) {
            $certs[$r->userid][] = ['id' => $r->id, 'kind' => get_string('kind_' . $r->kind, $c), 'official' => $r->kind === 'official',
                'code' => $r->number ?: $r->code, 'hours' => $r->hours, 'revoked' => (bool) $r->revoked,
                'auto' => (bool) $r->auto, 'url' => issuer::file_url($r->id), 'date' => issuer::date((int) $r->timecreated)];
        }
        $rows = [];
        foreach (array_slice($students, $page * $perpage, $perpage, true) as $u) {
            [$met, $reason, $done, $grade] = issuer::check($u, $config);
            $mine = $certs[$u->id] ?? [];
            $rows[] = ['id' => $u->id, 'fullname' => fullname($u), 'email' => $u->email, 'idnumber' => issuer::idnumber($u),
                'noid' => issuer::idnumber($u) === '', 'editurl' => (new moodle_url('/user/editadvanced.php', ['id' => $u->id]))->out(false),
                'completed' => $done > 0, 'completeddate' => $done ? issuer::date($done) : '',
                'grade' => $grade === null ? '—' : format_float($grade, 1, true, true) . '%',
                'met' => $met, 'reason' => $reason ? get_string($reason, $c, $pct) : '', 'certs' => $mine, 'hascerts' => !empty($mine)];
        }
        $data += ['rows' => $rows, 'hasrows' => !empty($rows), 'total' => $total, 'hours' => $hours,
            'auto' => (bool) $config->auto, 'autotext' => get_string($config->auto ? 'auto_on' : 'auto_off', $c, $pct),
            'completionmissing' => !issuer::completion_ready($courseid),
            'completionurl' => (new moodle_url('/course/completion.php', ['id' => $courseid]))->out(false),
            'paging' => $OUTPUT->paging_bar($total, $page, $perpage, $url, 'page')];
    } else if ($tab === 'official') {
        $students = issuer::students($courseid);
        $rows = [];
        foreach ($DB->get_records('local_neuronacert_inbox', ['courseid' => $courseid], 'id') as $r) {
            $o = [['id' => 0, 'name' => get_string('choosestudent', $c), 'selected' => !$r->userid]];
            foreach ($students as $u) {
                $o[] = ['id' => $u->id, 'name' => fullname($u) . (($i = issuer::idnumber($u)) !== '' ? ' · ' . $i : ''),
                    'selected' => $u->id == $r->userid];
            }
            $rows[] = ['id' => $r->id, 'filename' => $r->filename, 'number' => $r->number, 'cedula' => $r->cedula, 'holder' => $r->holder,
                'hours' => $r->hours, 'students' => $o, 'matched' => $r->userid > 0, 'url' => issuer::file_url($r->id, 'inbox'),
                'matchtext' => get_string('match_' . ($r->matchedby ?: 'none'), $c), 'byid' => $r->matchedby === 'id'];
        }
        $data += ['rows' => $rows, 'hasrows' => !empty($rows), 'total' => count($rows)];
    } else {
        $iso = fn($t) => $t ? userdate($t, '%Y-%m-%d', 99, false) : '';
        $tpls = [];
        foreach (template::options() as $id => $name) {
            $tpls[] = ['id' => $id, 'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), 'selected' => $id == $config->tplid];
        }
        $data += ['v' => ['hours' => $config->hours ?: '', 'defaulthours' => $config->tplid ? template::get($config->tplid)->hours : '',
                'certname' => $config->certname, 'modality' => $config->modality, 'city' => $config->city, 'approach' => $config->approach,
                'startdate' => $iso($config->startdate), 'enddate' => $iso($config->enddate), 'mingrade' => $pct],
            'coursename' => html_entity_decode(format_string(get_course($courseid)->fullname), ENT_QUOTES, 'UTF-8'),
            'templates' => $tpls, 'bycourse' => $config->datemode === 'course', 'auto' => (bool) $config->auto,
            'inclusive' => (bool) $config->inclusive, 'completionmissing' => !issuer::completion_ready($courseid),
            'completionurl' => (new moodle_url('/course/completion.php', ['id' => $courseid]))->out(false)];
    }
}
if ($tab === 'templates') {
    $rows = [];
    foreach (template::options() as $id => $name) {
        $t = template::get($id);
        $rows[] = ['id' => $id, 'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'), 'hours' => $t->hours,
            'orientation' => get_string($t->orientation === 'P' ? 'portrait' : 'landscape', $c),
            'background' => template::image($id, 'background') !== null,
            'used' => $DB->count_records('local_neuronacert_course', ['tplid' => $id]),
            'editurl' => (new moodle_url('/local/neuronacert/template.php', ['id' => $id]))->out(false),
            'previewurl' => (new moodle_url('/local/neuronacert/preview.php', ['id' => $id]))->out(false)];
    }
    $data += ['rows' => $rows, 'hasrows' => !empty($rows)];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronacert/index', $data);
echo $OUTPUT->footer();
