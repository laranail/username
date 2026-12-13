<?php

declare(strict_types=1);

/**
 * Every workflow declares `permissions`, so `GITHUB_TOKEN` is scoped rather than inheriting the
 * repository default, which on many repositories is read/write.
 *
 * This is guarded here rather than left to CodeQL because CodeQL comments only on files a pull
 * request changes. `phpstan.yml` had been missing its block since the workflow was written and no
 * review ever mentioned it -- the finding only surfaced because an unrelated change touched
 * `run-tests.yml`. A gap nothing can report is a gap nobody fixes.
 */
it('declares permissions in every workflow', function (): void {
    $dir = dirname(__DIR__, 2) . '/.github/workflows';

    $files = glob($dir . '/*.yml') ?: [];

    // Assert the size of what was inspected: a glob that stops matching would otherwise report a
    // clean tree rather than a broken search. 4 workflows when written.
    expect(count($files))->toBeGreaterThanOrEqual(4);

    $missing = [];

    foreach ($files as $file) {
        $yaml = (string) file_get_contents($file);

        // Either a top-level block or one on every job satisfies the rule; the org standard is
        // read-only at the top, widened per job where a job genuinely writes.
        $hasTopLevel = preg_match('/^permissions:/m', $yaml) === 1;
        $hasPerJob = preg_match('/^\s+permissions:/m', $yaml) === 1;

        if (! $hasTopLevel && ! $hasPerJob) {
            $missing[] = basename($file);
        }
    }

    expect($missing)->toBe([]);
});
