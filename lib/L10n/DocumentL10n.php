<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\L10n;

use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * The language of everything that leaves the app as a document - dunning letters, PDF exports, the SEPA file and
 * default texts that get stored (a fee's description).
 *
 * If the administrator configured an instance language (`default_language` or `force_language` in config.php), that
 * one: a club's letters then read the same no matter which board member prints them. Otherwise the language of the
 * person creating the document - Nextcloud itself would fall back to English there, which would turn the letters of
 * a German club English just because nobody set a default.
 *
 * A document a member creates for themselves (renewing the membership under "My data") is no document of that member:
 * it speaks the language the club's fee runs were made in (remember()), not the member's own.
 */
class DocumentL10n {
    public function __construct(
        private IFactory $factory,
        private IConfig $config,
        private IL10N $userL10n,
        private ?IAppConfig $appConfig = null,
    ) {
    }

    public function get(): IL10N {
        return $this->configured() ? $this->factory->get('verein', $this->factory->findGenericLanguage('verein')) : $this->userL10n;
    }

    /** For documents nobody on the board writes: the language of the club's last fee run, else get(). */
    public function forClub(int $clubId): IL10N {
        $code = $this->configured() ? '' : ($this->appConfig?->getValueString('verein', self::key($clubId), '') ?? '');
        return $code !== '' && $this->factory->languageExists('verein', $code) ? $this->factory->get('verein', $code) : $this->get();
    }

    /** Keeps the language the board writes the club's documents in, for forClub(). */
    public function remember(int $clubId): void {
        if (!$this->configured()) {
            $this->appConfig?->setValueString('verein', self::key($clubId), $this->userL10n->getLanguageCode());
        }
    }

    private function configured(): bool {
        return $this->config->getSystemValue('force_language', false) !== false
            || $this->config->getSystemValue('default_language', false) !== false;
    }

    private static function key(int $clubId): string {
        return 'document_language_club_' . $clubId;
    }
}
