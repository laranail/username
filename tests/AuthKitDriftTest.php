<?php

declare(strict_types=1);

/**
 * The adapter is tested against verbatim copies of the authkit files it names. A copy that
 * drifts from authkit's own would prove the adapter against a contract nobody ships.
 */
it('keeps the authkit copies equal to authkit\'s own files', function (): void {
    $checkout = getenv('AUTHKIT_PATH') ?: dirname(__DIR__, 2) . '/authkit';

    if (! is_dir($checkout . '/src')) {
        $this->markTestSkipped('No authkit checkout at ' . $checkout . '; set AUTHKIT_PATH to compare.');
    }

    $pairs = [
        'Contracts/UsernameHistoryInterface.php' => 'UsernameHistoryInterface.php',
        'Events/UsernameChanged.php'             => 'UsernameChanged.php',
        'Support/AccountKey.php'                 => 'AccountKey.php',
    ];

    foreach ($pairs as $theirs => $ours) {
        expect(is_file($checkout . '/src/' . $theirs))->toBeTrue();
        expect(hash_file('sha256', __DIR__ . '/Fixtures/AuthKit/' . $ours))->toBe(hash_file('sha256', $checkout . '/src/' . $theirs));
    }

    expect($pairs)->toHaveCount(3);
});

it('detects drift: a copy with one byte changed no longer matches', function (): void {
    $copy = file_get_contents(__DIR__ . '/Fixtures/AuthKit/UsernameHistoryInterface.php');

    expect($copy)->not->toBeFalse()->and(strlen((string) $copy))->toBeGreaterThan(1000);
    expect(hash('sha256', $copy . ' '))->not->toBe(hash('sha256', (string) $copy));
});
