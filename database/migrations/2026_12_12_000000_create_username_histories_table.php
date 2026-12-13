<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;

return new #[Destructive(consequence: 'this drops every released username, so every reserved handle becomes available again')] class extends Migration
{
    public function up(): void
    {
        $name = $this->table();
        $schema = Schema::connection($this->connection());

        // Created only when absent, so running this twice, or on a database that already has the
        // table, is safe.
        if ($schema->hasTable($name)) {
            return;
        }

        $schema->create(
            $name,
            function (Blueprint $table): void {
                $table->id();

                // A morph, not a foreign key: several authenticatable models share the table, and
                // the deletion purge is the trait's job (a morph cannot cascade).
                $table->morphs('user');

                // Normalised, in clear. 255 is the widest a handle can usefully be and still sits
                // inside InnoDB's index limit with the timestamp beside it.
                $table->string('username');

                // The facts about the handle this row holds, copied off the state row as it was
                // released. Null for a handle that was current before anything recorded it.
                $table->timestamp('set_at')->nullable();
                $table->string('origin', 16)->nullable();

                // Metadata, stamped on write. Literal length, not read from config: a migration is
                // frozen history. 64 covers a uuid, a ulid, an integer key or a slug.
                $table->string('tenant_id', 64)->nullable()->index();

                $table->timestamp('released_at');

                $table->index(['user_type', 'user_id', 'released_at']);
                // The reserve-window lookup: one handle, recent releases.
                $table->index(['username', 'released_at']);
            },
        );
    }

    public function down(): void
    {
        Schema::connection($this->connection())->dropIfExists($this->table());
    }

    private function table(): string
    {
        $table = config('laranail.username-history.table', 'username_histories');

        return is_string($table) ? $table : 'username_histories';
    }

    private function connection(): ?string
    {
        $connection = config('laranail.username-history.connection');

        return is_string($connection) ? $connection : null;
    }
};
