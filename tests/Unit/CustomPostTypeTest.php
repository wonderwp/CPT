<?php

declare(strict_types=1);

namespace WonderWp\Component\CPT\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WonderWp\Component\CPT\CustomPostType;

final class CustomPostTypeTest extends TestCase
{
    public function testRegisterThrowsAnExplicitExceptionInsteadOfSilentlyDoingNothing(): void
    {
        $cpt = new CustomPostType('book');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageMatches('/99_Upgrading\.md/');

        $cpt->register();
    }
}
