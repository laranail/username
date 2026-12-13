<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;

return new #[Destructive(consequence: 'this drops the username state, including every forced-change flag and cooldown')] class extends Migration
{
    public function up(): void
    {
        $name = $this->table();
        $schema = Schema::connection($this->connection());

        if ($schema->hasTable($name)) {
            return;
        }

        $schema->create(
            $name,
            function (Blueprint $table): void {
                $table->id();

                $table->morphs('user');

                // One row per account. The unique index IS the cardinality: the store upserts
                // against it rather than checking first, because a check is a race.
                //
                // `tenant_id` is deliberately NOT in this index. NULL is not equal to NULL in a
                // unique index, so including the nullable column would accept unlimited duplicate
                // rows for the default, non-tenant installation. The upsert names
                // ('user_type', 'user_id') as its conflict target, so this index and that call
                // site must agree; a test pins it per driver, because MySQL ignores the stated
                // target and a wrong index would duplicate rows there silently.
                $table->unique(['user_type', 'user_id']);

                $table->string('tenant_id', 64)->nullable()->index();

                // When the CURRENT username was set, and where it came from. Null = unknown.
                $table->timestamp('set_at')->nullable();
                $table->string('origin', 16)->nullable();

                // The forced-change flag, and why.
                $table->timestamp('change_required_at')->nullable();
                $table->string('change_required_reason')->nullable();

                $table->timestamps();
            },
        );
    }

    public function down(): void
    {
        Schema::connection($this->connection())->dropIfExists($this->table());
    }

    private function table(): string
    {
        $table = config('laranail.username-history.states_table', 'username_states');

        return is_string($table) ? $table : 'username_states';
    }

    private function connection(): ?string
    {
        $connection = config('laranail.username-history.connection');

        return is_string($connection) ? $connection : null;
    }
};
