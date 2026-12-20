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

/**
 * Colors for the choices of an own field (#83): a JSON object choice => color name (CustomField::COLORS). A column of
 * its own, so that `options` stays the plain list of choices everything else reads.
 */
class Version020034Date20261220000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_custom_fields.option_colors';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        $table = $schema->getTable('verein_custom_fields');
        if (!$table->hasColumn('option_colors')) {
            $table->addColumn('option_colors', 'text', ['notnull' => false]);
        }

        return $schema;
    }
}
