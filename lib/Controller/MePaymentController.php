<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Controller;

use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Service\MemberPaymentService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Paying online under "My data". No permission needed: MemberPaymentService only ever acts for the person linked to
 * the current account.
 */
class MePaymentController extends Controller {
    use RespondsWithErrors;

    public function __construct($AppName, IRequest $request, private MemberPaymentService $payments, private IUserSession $userSession) {
        parent::__construct($AppName, $request);
    }

    /**
     * What the current user can pay, per club.
     *
     * @NoAdminRequired
     */
    public function index(): JSONResponse {
        return $this->answer(fn (string $uid) => ['clubs' => $this->payments->overview($uid)]);
    }

    /**
     * Starts paying an own fee; answers with the address of the payment page.
     *
     * @NoAdminRequired
     */
    #[UserRateLimit(limit: 30, period: 3600)]
    public function pay(int $feeId): JSONResponse {
        return $this->answer(fn (string $uid) => ['url' => $this->payments->pay($uid, $this->clubId(), $feeId)]);
    }

    /**
     * Creates the next fee (`period` and `amount` as offered) and starts paying it.
     *
     * @NoAdminRequired
     */
    #[UserRateLimit(limit: 10, period: 3600)]
    public function renew(): JSONResponse {
        return $this->answer(fn (string $uid) => ['url' => $this->payments->renew($uid, $this->clubId(),
            (string)$this->request->getParam('period', ''), (float)$this->request->getParam('amount', 0))]);
    }

    /**
     * Starts a donation of `amount` euros.
     *
     * @NoAdminRequired
     */
    #[UserRateLimit(limit: 10, period: 3600)]
    public function donate(): JSONResponse {
        return $this->answer(fn (string $uid) => ['url' => $this->payments->donate($uid, $this->clubId(), (float)$this->request->getParam('amount', 0))]);
    }

    /**
     * Looks for the current user's payments now instead of waiting for the background job.
     *
     * @NoAdminRequired
     */
    #[UserRateLimit(limit: 30, period: 3600)]
    public function check(): JSONResponse {
        return $this->answer(function (string $uid): array {
            $this->payments->check($uid);
            return [];
        });
    }

    private function clubId(): int {
        return (int)$this->request->getParam('clubId', 0);
    }

    /** @param callable(string): array $action */
    private function answer(callable $action): JSONResponse {
        try {
            $uid = $this->userSession->getUser()?->getUID() ?? throw new NotFoundException('');
            return new JSONResponse(['status' => 'ok'] + $action($uid));
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
}
