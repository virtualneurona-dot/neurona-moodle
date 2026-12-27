<?php
namespace local_neuronacert\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Certificate templates: page, images and the position of each element (millimetres).
 */
class template {

    const TABLE = 'local_neuronacert_tpl';
    /** Elements and whether their text can be edited. */
    const ELEMENTS = ['title', 'intro', 'name', 'idline', 'body', 'date', 'sign1', 'sign2', 'logo', 'qr', 'code', 'extra', 'extra2', 'extra3', 'extra4'];
    const IMAGES = ['background', 'logo', 'sign1', 'sign2'];
    const ALIGNS = ['L', 'C', 'R', 'J'];

    /** Variables that can be written in any text. */
    const VARS = ['nombre', 'apellidos_nombres', 'cedula', 'curso', 'horas', 'modalidad', 'enfoque', 'ciudad', 'fecha_inicio', 'fecha_fin',
        'fecha_emision', 'nota', 'centro', 'codigo'];

    public static function size(string $orientation): array {
        return $orientation === 'P' ? [210, 297] : [297, 210];
    }

    public static function defaults(string $o): array {
        $c = 'local_neuronacert';
        $e = function($x, $y, $w, $size, $align, $bold, $text, $on = 1) {
            return compact('on', 'x', 'y', 'w', 'size', 'align', 'bold', 'text');
        };
        $body = get_string('tpl_body', $c);
        if ($o === 'P') {
            return [
                'logo' => $e(80, 24, 50, 0, 'C', 0, ''),
                'title' => $e(20, 58, 170, 30, 'C', 1, get_string('tpl_title', $c)),
                'intro' => $e(20, 80, 170, 14, 'C', 0, get_string('tpl_intro', $c)),
                'name' => $e(20, 94, 170, 24, 'C', 1, '{nombre}'),
                'idline' => $e(20, 109, 170, 13, 'C', 0, get_string('tpl_id', $c)),
                'body' => $e(28, 126, 154, 13, 'C', 0, $body),
                'date' => $e(20, 172, 170, 12, 'C', 0, '{ciudad}, {fecha_emision}'),
                'sign1' => $e(25, 192, 70, 11, 'C', 0, get_string('tpl_sign1', $c)),
                'sign2' => $e(115, 192, 70, 11, 'C', 0, get_string('tpl_sign2', $c)),
                'qr' => $e(92, 240, 26, 0, 'C', 0, ''),
                'code' => $e(20, 268, 170, 9, 'C', 0, get_string('tpl_code', $c)),
                'extra' => $e(20, 276, 170, 9, 'C', 0, '', 0),
                'extra2' => $e(65, 150, 80, 12, 'C', 0, '', 0), 'extra3' => $e(65, 158, 80, 12, 'C', 0, '', 0),
                'extra4' => $e(65, 166, 80, 12, 'C', 0, '', 0),
            ];
        }
        return [
            'logo' => $e(28, 20, 52, 0, 'L', 0, ''),
            'title' => $e(28, 44, 190, 32, 'L', 1, get_string('tpl_title', $c)),
            'intro' => $e(28, 66, 190, 14, 'L', 0, get_string('tpl_intro', $c)),
            'name' => $e(28, 76, 240, 28, 'L', 1, '{nombre}'),
            'idline' => $e(28, 91, 190, 13, 'L', 0, get_string('tpl_id', $c)),
            'body' => $e(28, 105, 236, 14, 'L', 0, $body),
            'date' => $e(28, 134, 190, 12, 'L', 0, '{ciudad}, {fecha_emision}'),
            'sign1' => $e(28, 148, 72, 11, 'C', 0, get_string('tpl_sign1', $c)),
            'sign2' => $e(116, 148, 72, 11, 'C', 0, get_string('tpl_sign2', $c)),
            'qr' => $e(236, 146, 28, 0, 'C', 0, ''),
            'code' => $e(212, 176, 76, 9, 'C', 0, get_string('tpl_code', $c)),
            'extra' => $e(28, 190, 190, 9, 'L', 0, '', 0),
            'extra2' => $e(28, 122, 80, 12, 'L', 0, '', 0), 'extra3' => $e(112, 122, 80, 12, 'L', 0, '', 0),
            'extra4' => $e(196, 122, 60, 12, 'L', 0, '', 0),
        ];
    }

    public static function create(string $name, string $orientation): int {
        global $DB;
        $orientation = $orientation === 'P' ? 'P' : 'L';
        return (int) $DB->insert_record(self::TABLE, (object) ['name' => $name, 'orientation' => $orientation, 'hours' => 40,
            'layout' => json_encode(['color' => '', 'font' => 'manrope', 'elements' => self::defaults($orientation)]),
            'timemodified' => time()]);
    }

    public static function get(int $id): \stdClass {
        global $DB;
        $t = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        $l = json_decode($t->layout, true) ?: [];
        $t->color = (string) ($l['color'] ?? '');
        $t->font = (string) ($l['font'] ?? 'manrope');
        $t->elements = array_replace_recursive(self::defaults($t->orientation), $l['elements'] ?? []);
        return $t;
    }

    public static function options(): array {
        global $DB;
        return array_map('format_string', $DB->get_records_menu(self::TABLE, null, 'name', 'id, name'));
    }

    /** Cleans what comes from the editor: known elements, numbers inside the page, plain text. */
    public static function clean(array $in, string $orientation): array {
        [$pw, $ph] = self::size($orientation);
        $out = [];
        foreach (self::defaults($orientation) as $key => $def) {
            $e = is_array($in[$key] ?? null) ? $in[$key] : $def;
            $num = function($k, $min, $max) use ($e, $def) {
                $v = is_numeric($e[$k] ?? null) ? (float) $e[$k] : (float) $def[$k];
                return round(max($min, min($max, $v)), 1);
            };
            $out[$key] = [
                'on' => empty($e['on']) ? 0 : 1,
                'x' => $num('x', 0, $pw - 5), 'y' => $num('y', 0, $ph - 5), 'w' => $num('w', 5, $pw),
                'size' => $def['size'] ? $num('size', 6, 72) : 0,
                'align' => in_array($e['align'] ?? '', self::ALIGNS, true) ? $e['align'] : $def['align'],
                'bold' => empty($e['bold']) ? 0 : 1,
                'text' => \core_text::substr(clean_param((string) ($e['text'] ?? ''), PARAM_NOTAGS), 0, 1500),
            ];
        }
        return $out;
    }

    public static function save(int $id, string $name, int $hours, string $color, string $font, array $elements): void {
        global $DB;
        $t = self::get($id);
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'name' => $name, 'hours' => max(1, min(99999, $hours)),
            'layout' => json_encode(['color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : '',
                'font' => array_key_exists($font, pdf::FONTS) ? $font : 'manrope',
                'elements' => self::clean($elements, $t->orientation)]),
            'timemodified' => time()]);
    }

    public static function image(int $id, string $area): ?\stored_file {
        $files = get_file_storage()->get_area_files(SYSCONTEXTID, 'local_neuronacert', $area, $id, 'id DESC', false);
        return $files ? reset($files) : null;
    }

    public static function image_url(int $id, string $area): string {
        $f = self::image($id, $area);
        return $f ? \moodle_url::make_pluginfile_url(SYSCONTEXTID, 'local_neuronacert', $area, $id, '/', $f->get_filename())
            ->out(false, ['v' => $f->get_timemodified()]) : '';
    }

    /** Stores an uploaded PNG or JPG. */
    public static function set_image(int $id, string $area, ?string $path): void {
        $fs = get_file_storage();
        $ext = '';
        if ($path !== null) {
            $info = @getimagesize($path);
            $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'][$info[2] ?? 0] ?? '';
            if (!$ext || filesize($path) > 8 * 1024 * 1024 || $info[0] * $info[1] > 40000000) {
                throw new \moodle_exception('err_image', 'local_neuronacert');
            }
        }
        $fs->delete_area_files(SYSCONTEXTID, 'local_neuronacert', $area, $id);
        if ($path !== null) {
            $fs->create_file_from_pathname(['contextid' => SYSCONTEXTID, 'component' => 'local_neuronacert', 'filearea' => $area,
                'itemid' => $id, 'filepath' => '/', 'filename' => $area . '.' . $ext], $path);
        }
    }

    public static function duplicate(int $id): int {
        global $DB;
        $t = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        unset($t->id);
        $t->name = get_string('tpl_copyof', 'local_neuronacert', $t->name);
        $t->timemodified = time();
        $new = (int) $DB->insert_record(self::TABLE, $t);
        foreach (self::IMAGES as $area) {
            if ($f = self::image($id, $area)) {
                get_file_storage()->create_file_from_storedfile(['itemid' => $new], $f);
            }
        }
        return $new;
    }

    public static function delete(int $id): void {
        global $DB;
        if ($DB->record_exists('local_neuronacert_course', ['tplid' => $id])) {
            throw new \moodle_exception('err_tplused', 'local_neuronacert');
        }
        foreach (self::IMAGES as $area) {
            get_file_storage()->delete_area_files(SYSCONTEXTID, 'local_neuronacert', $area, $id);
        }
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }
}
