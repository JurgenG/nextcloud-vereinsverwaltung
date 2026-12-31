<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Donation>
 */
class DonationMapper extends QBMapper {
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'verein_donations', Donation::class);
    }

    /** @return Donation[] paid donations, newest first */
    public function findPaidByClub(int $clubId): array {
        return $this->paidBy('club_id', $clubId);
    }

    /** @return Donation[] paid donations, newest first */
    public function findPaidByMember(int $memberId): array {
        return $this->paidBy('member_id', $memberId);
    }

    /** @return Donation[] donations not paid yet, of one member or of everybody */
    public function findOpen(?int $memberId = null): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($this->getTableName())
            ->where($qb->expr()->isNull('paid_at'))
            ->orderBy('id', 'ASC');
        if ($memberId !== null) {
            $qb->andWhere($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)));
        }
        return $this->findEntities($qb);
    }

    public function hasOpen(int $clubId): bool {
        return $this->findOpenByClub($clubId) !== [];
    }

    /** @return Donation[] donations not paid yet */
    public function findOpenByClub(int $clubId): array {
        return array_values(array_filter($this->findOpen(), fn (Donation $d) => $d->getClubId() === $clubId));
    }

    /** @return bool false if it was paid (or removed) in the meantime */
    public function deleteOpen(int $id): bool {
        $qb = $this->db->getQueryBuilder();
        return $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('paid_at'))
            ->executeStatement() === 1;
    }

    /** @return bool false if it was marked as paid already */
    public function markPaid(int $id, string $paidAt): bool {
        $qb = $this->db->getQueryBuilder();
        return $qb->update($this->getTableName())
            ->set('paid_at', $qb->createNamedParameter($paidAt))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('paid_at'))
            ->executeStatement() === 1;
    }

    public function deleteByClub(int $clubId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    /** @return Donation[] */
    private function paidBy(string $column, int $id): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($this->getTableName())
            ->where($qb->expr()->eq($column, $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNotNull('paid_at'))
            ->orderBy('paid_at', 'DESC')
            ->addOrderBy('id', 'DESC');
        return $this->findEntities($qb);
    }
}
