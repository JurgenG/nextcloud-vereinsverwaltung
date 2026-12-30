<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * verein_audit_log.action is 20 characters wide. SQLite accepts a longer text, MySQL, MariaDB and PostgreSQL refuse it,
 * so an entry written by a too long action name failed on those databases only ("payment_link_withdraw" did).
 */
class AuditActionLengthTest extends TestCase {
    private const COLUMN_LENGTH = 20;

    public function testEveryAuditActionFitsTheColumn(): void {
        $found = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../lib'));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string)file_get_contents($file->getPathname());
            // ->record($clubId, 'entity', $id, 'action'
            preg_match_all("/->record\([^,;]+,\s*'[a-z_]+',\s*[^,;]+,\s*'([a-z_]+)'/", $code, $m);
            foreach ($m[1] as $action) {
                $found++;
                $this->assertLessThanOrEqual(self::COLUMN_LENGTH, strlen($action), $file->getFilename() . ": audit action '$action' is too long for the column");
            }
        }
        $this->assertGreaterThan(20, $found, 'the pattern no longer finds the audit calls');
    }
}
