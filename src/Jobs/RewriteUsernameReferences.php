<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Container\Container;
use Simtabi\Laranail\Username\Contracts\RewritesUsernameReferences;

/** Runs one registered rewriter off the request, for one rename. */
final class RewriteUsernameReferences implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @param class-string<RewritesUsernameReferences> $rewriter */
    public function __construct(
        public readonly string $rewriter,
        public readonly string $userType,
        public readonly string $userId,
        public readonly string $from,
        public readonly string $to,
    ) {}

    public function handle(Container $container): void
    {
        $rewriter = $container->make($this->rewriter);

        if ($rewriter instanceof RewritesUsernameReferences) {
            $rewriter->rewrite($this->userType, $this->userId, $this->from, $this->to);
        }
    }
}
