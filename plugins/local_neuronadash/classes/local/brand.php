<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Look of the dashboard on each site: name, colours (own, or taken from the theme) and the developer credit.
 * Colours are resolved in PHP, so the dashboard does not depend on the CSS variables of any theme.
 */
class brand {

    const C = 'local_neuronadash';
    /** Calm palettes: [main, dark, accent]. */
    const PALETTES = [
        'blue' => ['#2f62ab', '#1e3e63', '#00807e'],
        'turquoise' => ['#00807e', '#0d4f55', '#2f62ab'],
        'sky' => ['#2b7fa3', '#1f4e6b', '#00807e'],
        'violet' => ['#7d5a9b', '#5d2d7a', '#2f62ab'],
    ];
    /** Names under which the usual themes keep their main colour. */
    const THEME_SETTINGS = ['brandcolor', 'main_color', 'maincolor', 'primarycolour', 'primarycolor', 'primary_color', 'themecolor', 'brandprimary'];

    /** Checkbox settings are on until somebody turns them off. */
    public static function enabled(string $name): bool {
        $value = get_config(self::C, $name);
        return $value === false || (bool) $value;
    }

    /** Card background in dark mode (--nvd-card in styles.css). */
    const DARK_CARD = '#252e3a';

    public static function title(): string {
        $title = trim((string) get_config(self::C, 'dashtitle'));
        return $title !== '' ? format_string($title) : get_string('defaulttitle', self::C);
    }

    protected static function hex(?string $value): ?string {
        $value = strtolower(trim((string) $value));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            $value = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : null;
    }

    protected static function rgb(string $hex): array {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    /** Mixes two colours; $amount is the share of $with (0 to 1). */
    public static function mix(string $hex, string $with, float $amount): string {
        [$a, $b] = [self::rgb($hex), self::rgb($with)];
        $out = '#';
        for ($i = 0; $i < 3; $i++) {
            $out .= sprintf('%02x', (int) round($a[$i] * (1 - $amount) + $b[$i] * $amount));
        }
        return $out;
    }

    /** WCAG contrast ratio against white. */
    public static function contrast_white(string $hex): float {
        $l = array_map(function($v) {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
        }, self::rgb($hex));
        return 1.05 / (0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2] + 0.05);
    }

    /** Darkens a colour until white text on it is readable. */
    public static function readable(string $hex): string {
        for ($i = 0; $i < 20 && self::contrast_white($hex) < 4.5; $i++) {
            $hex = self::mix($hex, '#000000', 0.08);
        }
        return $hex;
    }

    /** Lightens a colour until it is readable as text on the tinted dark cards. */
    protected static function for_dark(string $hex): string {
        $under = self::contrast_white(self::mix($hex, self::DARK_CARD, 0.7));
        $out = self::mix($hex, '#ffffff', 0.35);
        for ($i = 0; $i < 20 && $under / self::contrast_white($out) < 5; $i++) {
            $out = self::mix($out, '#ffffff', 0.12);
        }
        return $out;
    }

    protected static function theme_color(): ?string {
        global $PAGE;
        foreach (self::THEME_SETTINGS as $name) {
            $hex = self::hex($PAGE->theme->settings->$name ?? null);
            if ($hex && self::contrast_white($hex) > 1.3) { // Skip white or nearly white.
                return $hex;
            }
        }
        return null;
    }

    /**
     * Palette chosen in the settings, with the individual colours on top of it.
     *
     * @return string[] [main, dark, accent, page background]
     */
    public static function colors(): array {
        $palette = (string) get_config(self::C, 'palette');
        [$main, $dark, $accent] = self::PALETTES[$palette] ?? self::PALETTES['blue'];
        $theme = $palette === 'theme' ? self::theme_color() : null;
        $own = self::hex(get_config(self::C, 'color1'));
        if ($own || $theme) {
            $main = self::readable($own ?: $theme);
            $dark = self::mix($main, '#000000', 0.38);
        }
        $own = self::hex(get_config(self::C, 'color2'));
        $dark = $own ? self::readable($own) : $dark;
        $own = self::hex(get_config(self::C, 'color3'));
        $accent = $own ? self::readable($own) : $accent;
        // The page background always stays light, so dark text on it is readable.
        $back = self::hex(get_config(self::C, 'color4')) ?: self::mix($main, '#ffffff', 0.95);
        while (self::contrast_white($back) > 1.35) {
            $back = self::mix($back, '#ffffff', 0.2);
        }
        return [$main, $dark, $accent, $back];
    }

    /** Value of the style attribute of the dashboard container. */
    public static function style(): string {
        [$main, $dark, $accent, $back] = self::colors();
        return "--nvd-p:$main;--nvd-s:$dark;--nvd-a:$accent;--nvd-soft:$back"
            . ';--nvd-tint:' . self::mix($main, '#ffffff', 0.9)
            . ';--nvd-stint:' . self::mix($dark, '#ffffff', 0.9)
            . ';--nvd-atint:' . self::mix($accent, '#ffffff', 0.9)
            // Solid backgrounds under white text (same in light and dark) and the versions for the dark mode of the site.
            . ";--nvd-pf:$main;--nvd-sf:$dark"
            . ';--nvd-dp:' . self::for_dark($main) . ';--nvd-da:' . self::for_dark($accent)
            . ';--nvd-dtint:' . self::mix($main, self::DARK_CARD, 0.7) . ';--nvd-datint:' . self::mix($accent, self::DARK_CARD, 0.7);
    }

    /** Context shared by every page of the dashboard. */
    public static function context(): array {
        global $OUTPUT, $SITE;
        $position = get_config(self::C, 'creditposition');
        if (!in_array($position, ['br', 'bl', 'tr'], true)) {
            $position = 'br';
        }
        $logo = self::enabled('sitelogo') ? $OUTPUT->get_compact_logo_url(null, 120) : null;
        return [
            'style' => self::style(),
            'dashtitle' => self::title(),
            'sitename' => format_string($SITE->fullname),
            'haslogo' => (bool) $logo,
            'sitelogo' => $logo ? $logo->out(false) : '',
            'credittop' => $position === 'tr',
            'creditbottom' => $position !== 'tr',
            'creditclass' => $position,
            'creditlogo' => $OUTPUT->image_url('neurona', self::C)->out(false),
            'crediturl' => 'https://neurona360.com',
        ];
    }
}
