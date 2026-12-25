<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Members pay by themselves: links that expire, and donations. */
class Version020036Date20261225010000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_donations, verein_clubs.donations_enabled and verein_payment_links.expires_at';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        $links = $schema->getTable('verein_payment_links');
        if (!$links->hasColumn('expires_at')) {
            $links->addColumn('expires_at', 'string', ['notnull' => false, 'length' => 20]);
        }
        $clubs = $schema->getTable('verein_clubs');
        if (!$clubs->hasColumn('donations_enabled')) {
            $clubs->addColumn('donations_enabled', 'boolean', ['notnull' => false, 'default' => false]);
        }
        if (!$schema->hasTable('verein_donations')) {
            $table = $schema->createTable('verein_donations');
            $table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('club_id', 'integer', ['notnull' => true]);
            $table->addColumn('member_id', 'integer', ['notnull' => true]);
            $table->addColumn('amount_cents', 'integer', ['notnull' => true]);
            $table->addColumn('payment_id', 'string', ['notnull' => true, 'length' => 64]);
            $table->addColumn('created_at', 'string', ['notnull' => true, 'length' => 20]);
            $table->addColumn('paid_at', 'string', ['notnull' => false, 'length' => 20]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['club_id'], 'vn_don_club_idx');
            $table->addIndex(['member_id'], 'vn_don_member_idx');
        }

        return $schema;
    }
}
