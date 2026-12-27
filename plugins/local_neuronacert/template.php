<?php
/**
 * Template editor: images, texts and position of each element.
 */
require(__DIR__ . '/../../config.php');

use local_neuronacert\local\pdf;
use local_neuronacert\local\template;
use local_neuronadash\local\brand;

require_login(null, false);
$context = context_system::instance();
require_capability('local/neuronacert:manage', $context);
$c = 'local_neuronacert';
$id = required_param('id', PARAM_INT);
$t = template::get($id);
$url = new moodle_url('/local/neuronacert/template.php', ['id' => $id]);
$back = new moodle_url('/local/neuronacert/index.php', ['tab' => 'templates']);
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('tpl_edit', $c));
$PAGE->set_heading(get_string('tpl_edit', $c));
$PAGE->add_body_class('nvd-page');
$error = '';

if (data_submitted() && confirm_sesskey()) {
    try {
        $in = json_decode(required_param('layout', PARAM_RAW), true);
        if (!is_array($in)) {
            throw new moodle_exception('invalidformdata');
        }
        if (optional_param('reset', 0, PARAM_BOOL)) {
            $in = template::defaults($t->orientation);
        }
        template::save($id, core_text::substr(trim(required_param('name', PARAM_TEXT)) ?: $t->name, 0, 250),
            required_param('hours', PARAM_INT), optional_param('owncolor', 0, PARAM_BOOL) ? required_param('color', PARAM_TEXT) : '',
            required_param('font', PARAM_ALPHANUM), $in);
        foreach (template::IMAGES as $area) {
            $f = $_FILES[$area] ?? null;
            if ($f && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
                template::set_image($id, $area, $f['tmp_name']);
            } else if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
                throw new moodle_exception('err_image', $c);
            } else if (optional_param('del_' . $area, 0, PARAM_BOOL)) {
                template::set_image($id, $area, null);
            }
        }
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
        $t = template::get($id);
    }
}

[$pw, $ph] = template::size($t->orientation);
[$main, $dark] = pdf::colors($t->color);
$images = [];
foreach (template::IMAGES as $area) {
    $u = template::image_url($id, $area);
    $images[] = ['area' => $area, 'label' => get_string('img_' . $area, $c), 'hint' => get_string('img_' . $area . '_hint', $c, "$pw × $ph mm"),
        'url' => $u, 'has' => $u !== ''];
}
$editor = ['pw' => $pw, 'ph' => $ph, 'elements' => $t->elements, 'color' => $main, 'dark' => $dark, 'tint' => brand::mix($main, '#ffffff', 0.88),
    'images' => array_column($images, 'url', 'area'),
    'labels' => array_combine(template::ELEMENTS, array_map(fn($k) => get_string('el_' . $k, $c), template::ELEMENTS))];
$sm = fn($k) => get_string('sample_' . $k, $c);
$sample = ['nombre' => $sm('name'), 'apellidos_nombres' => $sm('surname'), 'cedula' => '1700000000', 'curso' => $sm('course'), 'horas' => $t->hours,
    'modalidad' => get_string('virtual', $c), 'enfoque' => $sm('approach'), 'ciudad' => 'Quito', 'fecha_inicio' => '01/03/2026', 'fecha_fin' => '31/03/2026',
    'fecha_emision' => \local_neuronacert\local\issuer::longdate(time()), 'nota' => '95%', 'centro' => html_entity_decode(format_string($SITE->fullname), ENT_QUOTES, 'UTF-8'), 'codigo' => 'ABCD-EFGH-JKLM'];
$data = [
    'action' => $url->out(false), 'backurl' => $back->out(false), 'sesskey' => sesskey(), 'haserror' => $error !== '', 'error' => $error,
    'name' => $t->name, 'hours' => $t->hours, 'color' => $main, 'owncolor' => $t->color !== '',
    'fonts' => array_map(fn($k, $n) => ['id' => $k, 'name' => $n, 'selected' => $k === $t->font], array_keys(pdf::FONTS), pdf::FONTS),
    'images' => $images, 'vars' => array_map(fn($v) => ['v' => '{' . $v . '}'], template::VARS),
    'editor' => json_encode($editor), 'orientation' => $t->orientation, 'sample' => json_encode($sample), 'pw' => $pw, 'ph' => $ph,
    'previewurl' => (new moodle_url('/local/neuronacert/preview.php', ['id' => $id]))->out(false),
] + brand::context();
$PAGE->requires->js(new moodle_url('/local/neuronacert/editor.js', ['v' => get_config($c, 'version')]));
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_neuronacert/template', $data);
echo $OUTPUT->footer();
