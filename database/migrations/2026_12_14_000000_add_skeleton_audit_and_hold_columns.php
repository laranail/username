<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;

return new #[Destructive(consequence: 'this drops the lookalike skeletons, the record of who renamed an account and why, and every hold kept for a deleted account')] class extends Migration
{
    public function up(): void
    {
        $histories = $this->histories();
        $states = $this->states();

        if (Schema::connection($this->connection())->hasColumn($histories, 'skeleton')) {
            return;
        }

        Schema::connection($this->connection())->table($histories, function (Blueprint $table): void {
            // The comparison form of the released handle (`Confusables::skeleton()`), so a lookalike
            // of a recently released handle is held back too.
            $table->string('skeleton')->nullable()->index();

            // Who made the change and why. An admin rename is the one that needs it; null for a
            // holder's own change. `changed_by_id` is a string because the actor's key may be a
            // uuid or a ulid.
            $table->string('changed_by_type')->nullable();
            $table->string('changed_by_id', 64)->nullable();
            $table->string('reason')->nullable();

            // A hold that outlives the ordinary reserve window: set when the account was deleted
            // and the application asked for its handle to stay reserved. Null means the ordinary
            // window from `released_at`.
            $table->timestamp('reserved_until')->nullable()->index();
        });

        Schema::connection($this->connection())->table($states, function (Blueprint $table): void {
            // The skeleton of the CURRENT username. Held here because the application's own users
            // table is not this package's to alter.
            $table->string('skeleton')->nullable()->index();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection());

        if ($schema->hasColumn($this->histories(), 'skeleton')) {
            $schema->table($this->histories(), function (Blueprint $table): void {
                $table->dropIndex(['skeleton']);
                $table->dropIndex(['reserved_until']);
                $table->dropColumn(['skeleton', 'changed_by_type', 'changed_by_id', 'reason', 'reserved_until']);
            });
        }

        if ($schema->hasColumn($this->states(), 'skeleton')) {
            $schema->table($this->states(), function (Blueprint $table): void {
                $table->dropIndex(['skeleton']);
                $table->dropColumn('skeleton');
            });
        }
    }

    private function histories(): string
    {
        $table = config('laranail.username.table', 'username_histories');

        return is_string($table) ? $table : 'username_histories';
    }

    private function states(): string
    {
        $table = config('laranail.username.states_table', 'username_states');

        return is_string($table) ? $table : 'username_states';
    }

    private function connection(): ?string
    {
        $connection = config('laranail.username.connection');

        return is_string($connection) ? $connection : null;
    }
};
