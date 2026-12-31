<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Controller;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Service\DonationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/** The club's online donations, for the treasurer. */
class DonationController extends Controller {
    use RespondsWithErrors;

    public function __construct($AppName, IRequest $request, private DonationService $donations) {
        parent::__construct($AppName, $request);
    }

    /**
     * @NoAdminRequired
     */
    #[RequirePermission('verein.finance.read')]
    public function index(): JSONResponse {
        try {
            return new JSONResponse(['status' => 'ok', 'donations' => $this->donations->paidInClub((int)$this->request->getParam('clubId', 0))]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
}
