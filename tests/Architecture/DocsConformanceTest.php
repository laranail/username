<?php

declare(strict_types=1);

use Simtabi\Laranail\Package\Tools\Testing\AssertsDocsConformance;

uses(AssertsDocsConformance::class);

/**
 * The docs standard, enforced rather than described.
 *
 * The floor is the page count measured on 2026-12-12, so a glob that stops matching fails
 * here instead of reporting a clean tree. Raise it when pages are added.
 */
it('conforms to the docs standard', function (): void {
    $this->assertDocsConformToStandard(dirname(__DIR__, 2), minimumPages: 32);
});
