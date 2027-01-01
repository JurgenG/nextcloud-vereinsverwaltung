<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Controller\ExportController;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\Member;
use OCA\Verein\Service\Export\CsvExporter;
use OCA\Verein\Service\Export\PdfExporter;
use OCA\Verein\Service\FeeService;
use OCA\Verein\Service\MemberService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class ExportControllerTest extends TestCase {
    public function testTheFeeExportsGetTheNamesOfTheMembers(): void {
        $member = new Member();
        $member->setId(7);
        $member->setFirstName('Max');
        $member->setName('Mustermann');
        $fee = new Fee();
        $fee->setId(1);
        $fee->setMemberId(7);
        $members = $this->createMock(MemberService::class);
        $members->method('findAll')->with(3)->willReturn([$member]);
        $fees = $this->createMock(FeeService::class);
        $fees->method('findAll')->with(3)->willReturn([$fee]);

        // the response itself cannot be built with the OCP stubs (MemberControllerClubScopeTest)
        $csv = $this->createMock(CsvExporter::class);
        $csv->expects($this->once())->method('formatFees')->with([$fee], [7 => 'Max Mustermann'])->willReturn(['headers' => [], 'data' => []]);
        $csv->method('export')->willReturn(['content' => '', 'filename' => 'x.csv', 'mimeType' => 'text/csv']);
        $pdf = $this->createMock(PdfExporter::class);
        $pdf->expects($this->once())->method('exportFees')->with([$fee], [7 => 'Max Mustermann'])->willReturn(['content' => '', 'filename' => 'x.pdf', 'mimeType' => 'application/pdf']);

        $controller = new ExportController('verein', $this->createMock(IRequest::class), $members, $fees, $csv, $pdf);
        $controller->exportFeesAsCsv(3);
        $controller->exportFeesAsPdf(3);
    }
}
