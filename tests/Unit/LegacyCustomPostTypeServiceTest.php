<?php

declare(strict_types=1);

namespace WonderWp\Component\CPT\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\CPT\CustomPostTypeService;

final class LegacyCustomPostTypeServiceTest extends TestCase
{
    public function testMakeMetasAvailableInRestApiIsNowTheHarmlessDeprecatedStub(): void
    {
        $service = new CustomPostTypeService();

        $deprecations = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
            $deprecations[] = $errstr;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $result = $service->makeMetasAvailableInRestApi();
        } finally {
            restore_error_handler();
        }

        self::assertNull($result);
        self::assertCount(1, $deprecations);
        self::assertStringContainsString('makeMetasAvailableInRestApi', $deprecations[0]);
    }
}
