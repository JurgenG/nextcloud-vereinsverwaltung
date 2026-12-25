<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A member's online donation. Not a fee: it never appears in statistics, reminders or the SEPA export.
 *
 * @method int getClubId()
 * @method void setClubId(int $clubId)
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method int getAmountCents()
 * @method void setAmountCents(int $amountCents)
 * @method string getPaymentId()
 * @method void setPaymentId(string $paymentId)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 * @method string|null getPaidAt()
 * @method void setPaidAt(?string $paidAt)
 */
class Donation extends Entity {
    protected ?int $clubId = null;
    protected ?int $memberId = null;
    protected ?int $amountCents = null;
    /** the payment at Mollie */
    protected ?string $paymentId = null;
    protected ?string $createdAt = null;
    /** local time; null = not paid (yet) */
    protected ?string $paidAt = null;

    public function __construct() {
        $this->addType('clubId', 'integer');
        $this->addType('memberId', 'integer');
        $this->addType('amountCents', 'integer');
    }
}
