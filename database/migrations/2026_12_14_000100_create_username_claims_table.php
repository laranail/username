<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;

return new #[Destructive(consequence: 'this drops every approved claim on a reserved name, so a brand or office holder would lose the handle it was granted at the next change')] class extends Migration
{
    public function up(): void
    {
        $name = $this->table();
        $schema = Schema::connection($this->connection());

        if ($schema->hasTable($name)) {
            return;
        }

        $schema->create($name, function (Blueprint $table): void {
            $table->id();

            // The account allowed to hold a reserved name. A morph, as in the history table.
            $table->morphs('user');

            // The reserved name, normalised, in clear.
            $table->string('username');

            // Why it was granted: a ticket, a verification. Free text for the administrator.
            $table->string('reason')->nullable();
            $table->string('tenant_id', 64)->nullable()->index();
            $table->timestamp('granted_at');

            // One claim per account per name; asking twice is not a second claim.
            $table->unique(['user_type', 'user_id', 'username']);
            $table->index('username');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection())->dropIfExists($this->table());
    }

    private function table(): string
    {
        $table = config('laranail.username.claims_table', 'username_claims');

        return is_string($table) ? $table : 'username_claims';
    }

    private function connection(): ?string
    {
        $connection = config('laranail.username.connection');

        return is_string($connection) ? $connection : null;
    }
};
