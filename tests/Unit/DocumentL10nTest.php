<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\L10n\DocumentL10n;
use OCA\Verein\L10n\SourceL10n;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * Letters follow the instance language when the administrator set one, otherwise the person printing them -
 * never Nextcloud's bare English fallback.
 */
class DocumentL10nTest extends TestCase {
    private function documentL10n(array $system, string $generic): DocumentL10n {
        $factory = $this->createMock(IFactory::class);
        $factory->method('findGenericLanguage')->willReturn($generic);
        $factory->method('get')->willReturnCallback(fn (string $app, string $lang) => SourceL10n::fromAppLanguage($lang));
        $config = $this->createMock(IConfig::class);
        $config->method('getSystemValue')->willReturnCallback(fn (string $key, $default) => $system[$key] ?? $default);
        return new DocumentL10n($factory, $config, SourceL10n::fromAppLanguage('de'));
    }

    public function testAConfiguredDefaultLanguageWins(): void {
        $l = $this->documentL10n(['default_language' => 'en'], 'en')->get();
        $this->assertSame('en', $l->getLanguageCode());
        $this->assertSame('Payment reminder', $l->t('Payment reminder'));
    }

    public function testAForcedLanguageWinsToo(): void {
        $this->assertSame('en', $this->documentL10n(['force_language' => 'en'], 'en')->get()->getLanguageCode());
    }

    public function testWithoutAnInstanceLanguageTheUsersLanguageIsUsedNotEnglish(): void {
        // Nextcloud's findGenericLanguage() says "en" here, but that is only its last resort
        $l = $this->documentL10n([], 'en')->get();
        $this->assertSame('de', $l->getLanguageCode());
        $this->assertSame('Zahlungserinnerung', $l->t('Payment reminder'));
    }

    /** The service, as a person with the language $user sees it; $store stands for the app config shared by everybody. */
    private function withStore(array $system, string $user, \ArrayObject $store): DocumentL10n {
        $factory = $this->createMock(IFactory::class);
        $factory->method('findGenericLanguage')->willReturn('en');
        $factory->method('languageExists')->willReturnCallback(fn (string $app, string $lang) => in_array($lang, ['de', 'en', 'nl'], true));
        $factory->method('get')->willReturnCallback(fn (string $app, string $lang) => SourceL10n::fromAppLanguage($lang));
        $config = $this->createMock(IConfig::class);
        $config->method('getSystemValue')->willReturnCallback(fn (string $key, $default) => $system[$key] ?? $default);
        $appConfig = $this->createMock(IAppConfig::class);
        $appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value) use ($store): bool {
            $store[$key] = $value;
            return true;
        });
        $appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default) => $store[$key] ?? $default);
        return new DocumentL10n($factory, $config, SourceL10n::fromAppLanguage($user), $appConfig);
    }

    public function testAClubDocumentSpeaksTheLanguageTheBoardWroteItsFeeRunIn(): void {
        $store = new \ArrayObject();
        $member = $this->withStore([], 'nl', $store);
        $this->assertSame('nl', $member->forClub(7)->getLanguageCode(), 'nothing remembered yet: the member\'s own language');

        $this->withStore([], 'de', $store)->remember(7);
        $this->assertSame('de', $member->forClub(7)->getLanguageCode());
        $this->assertSame('nl', $member->forClub(8)->getLanguageCode(), 'another club has its own');
    }

    public function testRememberingKeepsTheLanguageOfWhoeverRanTheFeeRun(): void {
        $store = new \ArrayObject();
        $this->withStore([], 'de', $store)->remember(7);
        $this->assertSame(['document_language_club_7' => 'de'], $store->getArrayCopy());
    }

    public function testAnInstanceLanguageAlwaysWinsOverWhatWasRemembered(): void {
        $store = new \ArrayObject();
        $service = $this->withStore(['default_language' => 'en'], 'nl', $store);
        $service->remember(7);
        $this->assertSame([], $store->getArrayCopy(), 'nothing to remember: every document has the instance language');
        $store['document_language_club_7'] = 'de';
        $this->assertSame('en', $service->forClub(7)->getLanguageCode());
    }

    public function testALanguageThatIsGoneIsIgnored(): void {
        $store = new \ArrayObject(['document_language_club_7' => 'xx']);
        $this->assertSame('nl', $this->withStore([], 'nl', $store)->forClub(7)->getLanguageCode());
    }
}
