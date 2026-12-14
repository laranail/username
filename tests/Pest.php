<?php

declare(strict_types=1);

use Simtabi\Laranail\Username\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

// authkit is a suggestion, not a requirement. The adapter is tested against verbatim copies of the
// two authkit files it names, loaded only when the real package is not installed. AuthKitDriftTest
// keeps the copies equal to authkit's own files.
foreach (['UsernameHistoryInterface' => 'Simtabi\Laranail\AuthKit\Contracts\UsernameHistoryInterface', 'UsernameChanged' => 'Simtabi\Laranail\AuthKit\Events\UsernameChanged', 'AccountKey' => 'Simtabi\Laranail\AuthKit\Support\AccountKey'] as $file => $type) {
    if (! interface_exists($type) && ! class_exists($type)) {
        require_once __DIR__ . '/Fixtures/AuthKit/' . $file . '.php';
    }
}
