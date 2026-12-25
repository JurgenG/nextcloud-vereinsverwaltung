<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\MembershipMapper;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * What a member can pay online under "My data": their own unpaid fees, renewing the membership, donations.
 * Everything starts from the account's own person; another member's fee is "not found".
 */
class MemberPaymentService {
    private const UNPAID = ['open', 'overdue'];

    private IL10N $l;

    public function __construct(
        private MemberMapper $members,
        private MembershipMapper $memberships,
        private ClubMapper $clubs,
        private FeeMapper $fees,
        private MollieKeyService $keys,
        private PaymentLinkService $links,
        private FeeRunService $feeRun,
        private DonationService $donations,
        private IURLGenerator $url,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /** @return array<int, array{clubId: int, club: string, testMode: bool, fees: array, renewal: ?array, donations: bool}> the clubs that take online payments */
    public function overview(string $userId): array {
        $person = $this->members->findByUserId($userId);
        $out = [];
        foreach ($person === null ? [] : $this->memberships->findByMember($person->getId()) as $membership) {
            $clubId = $membership->getClubId();
            $status = $this->keys->status($clubId);
            $clubMembers = $status['configured'] ? $this->clubMembers($clubId) : [];
            $me = $clubMembers[$person->getId()] ?? null;
            if ($me === null || !$this->mayPay($me)) {
                continue;
            }
            $club = $this->clubs->find($clubId);
            $unpaid = $this->unpaid($me->getId(), $clubId);
            $out[] = [
                'clubId' => $clubId,
                'club' => $club->getName(),
                'testMode' => $status['mode'] === 'test',
                'fees' => array_map(fn (Fee $f) => [
                    'id' => $f->getId(),
                    'amount' => (float)$f->getAmount(),
                    'dueDate' => substr((string)$f->getDueDate(), 0, 10),
                    'description' => $f->getDescription(),
                    // the fee of a period, not a manual, admission or group fee
                    'membershipFee' => $f->getGroupId() === null && FeePeriod::covered($f->getPeriod()) !== null,
                ], $unpaid),
                'renewal' => $unpaid === [] && $this->paysOwnFees($me, $clubMembers) ? $this->feeRun->renewal($clubId, $me->getId()) : null,
                'donations' => (bool)$club->getDonationsEnabled() && !$me->isFormer(),
            ];
        }
        return $out;
    }

    /** @return string the address of the payment page */
    public function pay(string $userId, int $clubId, int $feeId): string {
        [$me] = $this->me($userId, $clubId);
        foreach ($this->unpaid($me->getId(), $clubId) as $fee) {
            if ($fee->getId() === $feeId) {
                return $this->links->urlFor($clubId, $feeId, $this->returnUrl());
            }
        }
        throw new NotFoundException($this->l->t('Fee not found'));
    }

    /**
     * @param string $period and $amount as shown to the member, checked again before the fee is created
     * @return string the address of the payment page
     */
    public function renew(string $userId, int $clubId, string $period, float $amount): string {
        [$me, $clubMembers] = $this->me($userId, $clubId);
        if (!$this->paysOwnFees($me, $clubMembers)) {
            throw new ValidationException($this->l->t('Someone else pays your fees. Please contact the board.'));
        }
        if ($this->unpaid($me->getId(), $clubId) !== []) {
            throw new ValidationException($this->l->t('Please pay your unpaid fees first'));
        }
        $fee = $this->feeRun->renew($clubId, $me->getId(), $period, $amount);
        return $this->links->urlFor($clubId, $fee->getId(), $this->returnUrl());
    }

    /** @return string the address of the payment page */
    public function donate(string $userId, int $clubId, float $amount): string {
        [$me] = $this->me($userId, $clubId);
        if ($me->isFormer()) {
            throw new NotFoundException($this->l->t('Member not found'));
        }
        return $this->donations->start($clubId, $me->getId(), $amount, $this->returnUrl());
    }

    /** Asks Mollie about this person's payments, so they see the result right after paying. */
    public function check(string $userId): void {
        $person = $this->members->findByUserId($userId) ?? throw new NotFoundException($this->l->t('No member is linked to your account'));
        $byClub = [];
        foreach ($this->fees->findByMember($person->getId()) as $fee) {
            if (in_array($fee->getStatus(), self::UNPAID, true)) {
                $byClub[$fee->getClubId()][] = $fee->getId();
            }
        }
        foreach ($byClub as $clubId => $feeIds) {
            $this->links->reconcile($clubId, $feeIds);
        }
        $this->donations->reconcile($person->getId());
    }

    /** @return array{Member, array<int, Member>} the account's person as a member of this club, and all its members */
    private function me(string $userId, int $clubId): array {
        $person = $this->members->findByUserId($userId);
        $clubMembers = $person === null ? [] : $this->clubMembers($clubId);
        $me = $person === null ? null : $clubMembers[$person->getId()] ?? null;
        if ($me === null || !$this->mayPay($me)) {
            throw new NotFoundException($this->l->t('Member not found'));
        }
        return [$me, $clubMembers];
    }

    /** @return array<int, Member> by member id */
    private function clubMembers(int $clubId): array {
        $out = [];
        foreach ($this->members->findByClub($clubId) as $member) {
            $out[$member->getId()] = $member;
        }
        return $out;
    }

    private function mayPay(Member $me): bool {
        return !$me->getDeactivated() && !$me->getDeceased();
    }

    /** @param array<int, Member> $clubMembers */
    private function paysOwnFees(Member $me, array $clubMembers): bool {
        return FeePayer::of($me->getId(), $clubMembers) === $me->getId();
    }

    /** @return Fee[] */
    private function unpaid(int $memberId, int $clubId): array {
        return array_values(array_filter($this->fees->findByMember($memberId),
            fn (Fee $f) => $f->getClubId() === $clubId && in_array($f->getStatus(), self::UNPAID, true) && $f->getAmount() > 0));
    }

    private function returnUrl(): string {
        return $this->url->linkToRouteAbsolute('verein.page.index') . '?payment=done';
    }
}
