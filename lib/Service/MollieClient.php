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
use Psr\Log\LoggerInterface;

/**
 * Calls to the Mollie API. Exceptions of the HTTP client are never logged or passed on: their message and trace can
 * contain the API key.
 */
class MollieClient {
    private const BASE_URL = 'https://api.mollie.com/v2';

    private IL10N $l;

    public function __construct(
        private IClientService $clients,
        private LoggerInterface $logger,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /**
     * @return array{status: int, data: array} any answer below 500 except a rejected key; the caller checks the status
     * @throws ValidationException if Mollie rejects the key
     * @throws DependencyMissingException if Mollie cannot be reached or gives no usable answer
     */
    public function request(#[\SensitiveParameter] string $key, string $method, string $path, ?array $body = null): array {
        $options = [
            'headers' => ['Authorization' => 'Bearer ' . $key],
            'timeout' => 10,
            'http_errors' => false,
        ];
        if ($body !== null) {
            $options['json'] = $body;
        }
        try {
            $response = $this->clients->newClient()->request($method, self::BASE_URL . $path, $options);
            $status = $response->getStatusCode();
            $data = json_decode((string)$response->getBody(), true);
        } catch (\Throwable $e) {
            throw $this->unavailable(get_class($e));
        }
        if ($status === 401 || $status === 403) {
            throw new ValidationException($this->l->t('Mollie does not accept this API key'));
        }
        if ($status === 429 || $status >= 500 || !is_array($data)) {
            throw $this->unavailable('HTTP ' . $status);
        }
        return ['status' => $status, 'data' => $data];
    }

    /** @param string $reason for the log, without request data */
    public function unavailable(string $reason): DependencyMissingException {
        $this->logger->warning('No usable answer from Mollie: ' . $reason, ['app' => 'verein']);
        return new DependencyMissingException($this->l->t('Mollie could not be reached or gave an unexpected answer. Please try again later.'));
    }
}
