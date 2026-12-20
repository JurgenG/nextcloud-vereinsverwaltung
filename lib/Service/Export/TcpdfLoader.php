<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service\Export;

/**
 * Loads the bundled TCPDF 7 on the first PDF, with the app's own fonts (fonts/, see the README there).
 *
 * TCPDF 7 is a facade over the tc-lib-* packages, so their classes must be found as well. Only those are registered, not
 * Composer's whole autoloader: in a development checkout that one also maps OCP\ to the unit tests' stubs, which would
 * take the place of Nextcloud's own classes.
 */
final class TcpdfLoader {
    public const FONT = 'dejavusans';

    /** @return bool whether the TCPDF class is there */
    public static function load(): bool {
        // another app may have loaded its own TCPDF: declaring the class a second time would be a fatal error
        if (class_exists('TCPDF', false)) {
            return true;
        }
        $root = dirname(__DIR__, 3);
        $tcpdf = $root . '/vendor/tecnickcom/tcpdf/tcpdf.php';
        $map = $root . '/vendor/composer/autoload_psr4.php';
        if (!is_file($tcpdf) || !is_file($map)) {
            return false;
        }
        self::registerLibraries(require $map);
        self::configure($root . '/fonts/');
        require_once $tcpdf;
        return class_exists('TCPDF', false);
    }

    /** @param array<string, string[]> $map namespace prefix => folders, as Composer writes it */
    private static function registerLibraries(array $map): void {
        $map = array_filter($map, fn (string $prefix) => str_starts_with($prefix, 'Com\\Tecnick\\'), ARRAY_FILTER_USE_KEY);
        // the longest prefix first: Com\Tecnick\Pdf\Font\ before Com\Tecnick\Pdf\
        krsort($map);
        spl_autoload_register(static function (string $class) use ($map): void {
            if (!str_starts_with($class, 'Com\\Tecnick\\')) {
                return;
            }
            foreach ($map as $prefix => $folders) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }
                foreach ($folders as $folder) {
                    $file = $folder . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                    if (is_file($file)) {
                        require_once $file;
                        return;
                    }
                }
            }
        });
    }

    /**
     * TCPDF's own configuration file, with the app's font as the default one: its Helvetica would need font files that
     * the library no longer ships. An error is an exception instead of the end of the request.
     */
    private static function configure(string $fonts): void {
        $constants = [
            'K_TCPDF_EXTERNAL_CONFIG' => true,
            'K_TCPDF_THROW_EXCEPTION_ERROR' => true,
            'K_PATH_FONTS' => $fonts,
            'K_BLANK_IMAGE' => '_blank.png',
            'PDF_PAGE_FORMAT' => 'A4',
            'PDF_PAGE_ORIENTATION' => 'P',
            'PDF_UNIT' => 'mm',
            'PDF_MARGIN_HEADER' => 5,
            'PDF_MARGIN_FOOTER' => 10,
            'PDF_IMAGE_SCALE_RATIO' => 1.25,
            'PDF_FONT_NAME_MAIN' => self::FONT,
            'PDF_FONT_MONOSPACED' => self::FONT,
            'HEAD_MAGNIFICATION' => 1.1,
            'K_CELL_HEIGHT_RATIO' => 1.25,
            'K_TITLE_MAGNIFICATION' => 1.3,
            'K_SMALL_RATIO' => 2 / 3,
            'K_TCPDF_CALLS_IN_HTML' => false,
            'K_ALLOWED_TCPDF_TAGS' => '',
            'K_TIMEZONE' => 'UTC',
        ];
        foreach ($constants as $name => $value) {
            if (!defined($name)) {
                define($name, $value);
            }
        }
    }
}
