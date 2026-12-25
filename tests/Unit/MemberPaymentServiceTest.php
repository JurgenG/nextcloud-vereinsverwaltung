<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\DonationService;
use OCA\Verein\Service\FeeRunService;
use OCA\Verein\Service\MemberPaymentService;
use OCA\Verein\Service\MollieKeyService;
use OCA\Verein\Service\PaymentLinkService;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** Members pay for themselves: only their own fees, only where the club takes online payments. */
class MemberPaymentServiceTest extends TestCase {
    private const RENEWAL = ['period' => '2027', 'amount' => 60.0, 'dueDate' => '2027-01-01', 'description' => 'Mitgliedsbeitrag 2027', 'early' => true];

    private Member $me;
    /** @var Fee[] */
    private array $fees = [];
    private bool $configured = true;
    private Club $club;
    private PaymentLinkService&MockObject $links;
    private FeeRunService&MockObject $feeRun;
    private DonationService&MockObject $donations;
    private MemberPaymentService $service;

    protected function setUp(): void {
        $this->me = $this->member(5);
        $this->club = new Club();
        $this->club->setId(1);
        $this->club->setName('Musterverein');
        $this->club->setDonationsEnabled(true);
        $members = $this->createMock(MemberMapper::class);
        $members->method('findByUserId')->willReturnCallback(fn (string $uid) => $uid === 'erika' ? $this->me : null);
        // only this person's clubs are asked for: club 1
        $members->method('findByClub')->willReturnCallback(fn (int $club) => $club === 1 ? [$this->me, $this->member(6)] : []);
        $memberships = $this->createMock(\OCA\Verein\Db\MembershipMapper::class);
        $memberships->method('findByMember')->willReturnCallback(fn () => [$this->me->getMembership()]);
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturnCallback(fn () => $this->club);
        $feeMapper = $this->createMock(FeeMapper::class);
        $feeMapper->method('findByMember')->willReturnCallback(fn (int $id) => array_values(array_filter($this->fees, fn (Fee $f) => $f->getMemberId() === $id)));
        $keys = $this->createMock(MollieKeyService::class);
        $keys->method('status')->willReturnCallback(fn () => ['configured' => $this->configured, 'mode' => 'test', 'profile' => 'x']);
        $this->links = $this->createMock(PaymentLinkService::class);
        $this->feeRun = $this->createMock(FeeRunService::class);
        $this->feeRun->method('renewal')->willReturn(self::RENEWAL);
        $this->donations = $this->createMock(DonationService::class);
        $url = $this->createMock(IURLGenerator::class);
        $url->method('linkToRouteAbsolute')->willReturn('https://cloud.example.org/apps/verein/');
        $this->service = new MemberPaymentService($members, $memberships, $clubs, $feeMapper, $keys, $this->links, $this->feeRun, $this->donations, $url, SourceL10n::fromAppLanguage('de'));
    }

    private function member(int $id): Member {
        $m = new Member();
        $m->setId($id);
        $ms = new Membership();
        $ms->setClubId(1);
        $ms->setMemberId($id);
        $ms->setJoinDate('2015-01-01');
        $m->setMembership($ms);
        return $m;
    }

    private function fee(int $id, int $memberId, string $status = 'open', ?string $period = '2026', int $clubId = 1): void {
        $f = new Fee();
        $f->setId($id);
        $f->setClubId($clubId);
        $f->setMemberId($memberId);
        $f->setAmount(60.0);
        $f->setStatus($status);
        $f->setPeriod($period);
        $f->setDueDate('2026-03-31 00:00:00');
        $this->fees[] = $f;
    }

    public function testUnpaidFeesComeBeforeRenewing(): void {
        $this->fee(10, 5);
        $this->fee(11, 5, 'paid');
        $this->fee(12, 6);
        $this->fee(13, 5, 'overdue', null);
        $club = $this->service->overview('erika')[0];
        $this->assertSame([[10, true], [13, false]], array_map(fn ($f) => [$f['id'], $f['membershipFee']], $club['fees']));
        $this->assertNull($club['renewal']);
        $this->assertTrue($club['donations']);
        $this->assertTrue($club['testMode']);
    }

    public function testWithNothingUnpaidRenewingIsOffered(): void {
        $this->fee(11, 5, 'paid');
        $this->assertSame(self::RENEWAL, $this->service->overview('erika')[0]['renewal']);
    }

    public function testNothingIsOfferedWithoutAMollieKeyOrToDeactivatedMembers(): void {
        $this->configured = false;
        $this->assertSame([], $this->service->overview('erika'));
        $this->configured = true;
        $this->me->getMembership()->setDeactivated(true);
        $this->assertSame([], $this->service->overview('erika'));
        $this->assertSame([], $this->service->overview('stranger'));
    }

    public function testFormerMembersCanOnlyPayWhatTheyOwe(): void {
        $this->me->getMembership()->setLeaveDate('2020-12-31');
        $this->fee(10, 5);
        $club = $this->service->overview('erika')[0];
        $this->assertCount(1, $club['fees']);
        $this->assertFalse($club['donations']);
        $this->expectException(NotFoundException::class);
        $this->service->donate('erika', 1, 25.0);
    }

    public function testWhoseFeesSomeoneElsePaysCannotRenew(): void {
        $this->me->getMembership()->setPayerMemberId(6);
        $this->assertNull($this->service->overview('erika')[0]['renewal']);
        $this->feeRun->expects($this->never())->method('renew');
        $this->expectException(ValidationException::class);
        $this->service->renew('erika', 1, '2027', 60.0);
    }

    public function testPayingTheOwnFee(): void {
        $this->fee(10, 5);
        $this->links->expects($this->once())->method('urlFor')->with(1, 10, 'https://cloud.example.org/apps/verein/?payment=done')->willReturn('https://pay.example.org/x');
        $this->assertSame('https://pay.example.org/x', $this->service->pay('erika', 1, 10));
    }

    /** @dataProvider notMine */
    public function testAnotherFeeIsNotFound(string $user, int $club, int $fee): void {
        $this->fee(10, 5);
        $this->fee(12, 6);
        $this->fee(14, 5, clubId: 2);
        $this->links->expects($this->never())->method('urlFor');
        $this->expectException(NotFoundException::class);
        $this->service->pay($user, $club, $fee);
    }

    public static function notMine(): array {
        return ['of another member' => ['erika', 1, 12], 'of another club' => ['erika', 1, 14], 'club without membership' => ['erika', 2, 14],
            'unknown' => ['erika', 1, 99], 'account without a member' => ['stranger', 1, 10]];
    }

    public function testRenewingCreatesTheFeeAndStartsThePayment(): void {
        $fee = new Fee();
        $fee->setId(20);
        $this->feeRun->expects($this->once())->method('renew')->with(1, 5, '2027', 60.0)->willReturn($fee);
        $this->links->expects($this->once())->method('urlFor')->with(1, 20)->willReturn('https://pay.example.org/x');
        $this->assertSame('https://pay.example.org/x', $this->service->renew('erika', 1, '2027', 60.0));
    }

    public function testRenewingWaitsForUnpaidFees(): void {
        $this->fee(10, 5);
        $this->feeRun->expects($this->never())->method('renew');
        $this->expectException(ValidationException::class);
        $this->service->renew('erika', 1, '2027', 60.0);
    }

    public function testCheckingAsksOnlyForTheOwnPayments(): void {
        $this->fee(10, 5);
        $this->fee(12, 6);
        $this->links->expects($this->once())->method('reconcile')->with(1, [10]);
        $this->donations->expects($this->once())->method('reconcile')->with(5);
        $this->service->check('erika');
    }
}
