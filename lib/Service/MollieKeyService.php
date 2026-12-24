<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\Http\Client\IClientService;
use OCP\IL10N;
use OCP\Security\ICredentialsManager;
use Psr\Log\LoggerInterface;

/**
 * Each club's own Mollie API key. It lives encrypted in Nextcloud's credentials store, not in the app's tables, so it is
 * never part of a backup; only keyFor() returns it, for calls to Mollie - no response or log may contain it.
 */
class MollieKeyService {
    private const PROFILE_URL = 'https://api.mollie.com/v2/profiles/me';

    private IL10N $l;

    public function __construct(
        private ICredentialsManager $credentials,
        private IClientService $clients,
        private LoggerInterface $logger,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /** @return array{configured: bool, mode: ?string, profile: ?string} what the club settings show, never the key */
    public function status(int $clubId): array {
        $stored = $this->stored($clubId);
        return [
            'configured' => $stored !== null,
            'mode' => $this->mode($stored),
            'profile' => $stored['profile'] ?? null,
        ];
    }

    public function keyFor(int $clubId): ?string {
        return $this->stored($clubId)['key'] ?? null;
    }

    /**
     * Stores the key once Mollie has accepted it; on any failure the previous key stays.
     *
     * @return array{configured: bool, mode: ?string, profile: ?string}
     * @throws ValidationException if it is not an API key or Mollie rejects it
     * @throws DependencyMissingException if Mollie cannot be asked
     */
    public function save(int $clubId, #[\SensitiveParameter] string $key): array {
        $key = trim($key);
        if (preg_match('/^(test|live)_[A-Za-z0-9]{20,100}$/D', $key) !== 1) {
            throw new ValidationException($this->l->t('This is not a Mollie API key (it starts with test_ or live_)'));
        }
        $profile = $this->profileName($key);
        $before = $this->mode($this->stored($clubId));
        $this->credentials->store('', $this->identifier($clubId), ['key' => $key, 'profile' => $profile]);
        $status = $this->status($clubId);
        $this->auditLog?->record($clubId, 'club', $clubId, 'update', ['mollieKey' => ['old' => $before, 'new' => $status['mode']]]);
        return $status;
    }

    public function remove(int $clubId): void {
        $before = $this->mode($this->stored($clubId));
        if ($this->forget($clubId)) {
            $this->auditLog?->record($clubId, 'club', $clubId, 'update', ['mollieKey' => ['old' => $before, 'new' => null]]);
        }
    }

    /** Removes the key without a log entry, for a club that is deleted or replaced by a backup. */
    public function forget(int $clubId): bool {
        return $this->credentials->delete('', $this->identifier($clubId)) > 0;
    }

    private function profileName(#[\SensitiveParameter] string $key): string {
        try {
            $response = $this->clients->newClient()->get(self::PROFILE_URL, [
                'headers' => ['Authorization' => 'Bearer ' . $key],
                'timeout' => 10,
                'http_errors' => false,
            ]);
            $status = $response->getStatusCode();
            $profile = json_decode((string)$response->getBody(), true);
        } catch (\Throwable $e) {
            // only the class: the message and the trace of an HTTP exception can contain the key
            $this->logger->warning('Mollie could not be reached: ' . get_class($e), ['app' => 'verein']);
            throw $this->unavailable();
        }
        if ($status === 401 || $status === 403) {
            throw new ValidationException($this->l->t('Mollie does not accept this API key'));
        }
        if ($status !== 200 || !is_array($profile) || !is_string($profile['name'] ?? null)) {
            $this->logger->warning('Unexpected answer from Mollie: HTTP ' . $status, ['app' => 'verein']);
            throw $this->unavailable();
        }
        return $profile['name'];
    }

    private function unavailable(): DependencyMissingException {
        return new DependencyMissingException($this->l->t('Mollie could not be reached. The API key was not saved, please try again later.'));
    }

    /** @return array{key: string, profile: string}|null */
    private function stored(int $clubId): ?array {
        $stored = $this->credentials->retrieve('', $this->identifier($clubId));
        return is_array($stored) && is_string($stored['key'] ?? null) ? $stored : null;
    }

    private function mode(#[\SensitiveParameter] ?array $stored): ?string {
        return $stored === null ? null : substr($stored['key'], 0, 4);
    }

    private function identifier(int $clubId): string {
        return 'verein/mollie/' . $clubId;
    }
}
