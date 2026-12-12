<?php

declare(strict_types=1);

namespace WonderWp\Component\CPT\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\CPT\Traits\HasLabels;
use WonderWp\Component\CPT\Traits\HasLabelsInterface;

/**
 * D3: before the fix, a class using only the HasLabels trait (without writing its own
 * provideLabels()) was a PHP fatal error ("class contains 1 abstract method"), not a catchable
 * exception — it can't be reproduced inside a PHPUnit run without crashing the whole process.
 * Manually confirmed pre-fix: declaring such a class via eval() fatals with exactly that message.
 * This test instead proves the post-fix contract: the trait alone satisfies the interface.
 */
final class HasLabelsTest extends TestCase
{
    public function testTraitAloneSatisfiesTheInterfaceWithNoOverride(): void
    {
        $instance = new UndecoratedPostType();

        self::assertSame([], $instance::provideLabels());
        self::assertSame([], $instance::getLabels());
    }

    public function testProvideLabelsReflectsLabelsFilledByAnOverride(): void
    {
        self::assertSame(['name' => 'Books'], DecoratedPostType::provideLabels());
        self::assertSame('Books', DecoratedPostType::getLabel('name'));
    }

    public function testDeprecatedWithLabelsAliasStillWorks(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
            $deprecations[] = $errstr;

            return true;
        }, E_USER_DEPRECATED);

        try {
            $labels = DecoratedPostType::withLabels();
        } finally {
            restore_error_handler();
        }

        self::assertSame(['name' => 'Books'], $labels);
        self::assertCount(1, $deprecations);
    }
}

final class UndecoratedPostType implements HasLabelsInterface
{
    use HasLabels;
}

final class DecoratedPostType implements HasLabelsInterface
{
    use HasLabels;

    public static function provideLabels(): array
    {
        static::$labels = ['name' => 'Books'];

        return static::getLabels();
    }
}
