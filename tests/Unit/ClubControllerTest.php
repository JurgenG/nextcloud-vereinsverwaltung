<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Controller\ClubController;
use OCA\Verein\Db\Club;
use OCA\Verein\Service\ClubService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class ClubControllerTest extends TestCase {
    /** The club form sends more fields than the controller knows: one it does not pass on is lost silently. */
    public function testEverySettingOfTheClubFormReachesTheService(): void {
        $form = file_get_contents(__DIR__ . '/../../js/components/Clubs.vue');
        $this->assertSame(1, preg_match('/const form = reactive\(\{(.*?)\}\)/', $form, $m));
        preg_match_all('/(\w+):/', $m[1], $fields);
        // sent together as addressBookFields
        $fields = array_diff($fields[1], ['addressBookAddress', 'addressBookBirthDate', 'addressBookPhoto']);
        $fields[] = 'addressBookFields';

        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(fn (string $name) => 'sent ' . $name);
        $got = [];
        $clubs = $this->createMock(ClubService::class);
        $clubs->method('update')->willReturnCallback(function (int $id, array $data) use (&$got): Club {
            $got = $data;
            return new Club();
        });
        $controller = (new \ReflectionClass(ClubController::class))->newInstanceWithoutConstructor();
        foreach (['request' => $request, 'clubService' => $clubs] as $property => $value) {
            (new \ReflectionProperty($controller, $property))->setValue($controller, $value);
        }
        $controller->update(1);
        foreach ($fields as $field) {
            $this->assertSame('sent ' . $field, $got[$field] ?? null, $field);
        }
    }
}
