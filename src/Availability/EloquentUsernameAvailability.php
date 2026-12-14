<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Availability;

use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Confusables;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Contracts\UsernameReservations;

/**
 * Taken means a live account (soft-deleted ones included: a handle is not free because its holder
 * is in the trash) holds it on any of the configured models; reserved means the history store says
 * another account released it inside the window. The comparison is case-insensitive.
 *
 * The models are `laranail.username.models`, or the framework's own user model when that is empty.
 * Each must use `HasUsername` and implement `UsernameHolder`, because the column name comes from
 * `usernameColumn()`; one that does not is ignored here and refused at boot by the trait.
 */
final readonly class EloquentUsernameAvailability implements UsernameAvailability
{
    public function __construct(
        private Repository $config,
        private UsernameHistoryStore $history,
    ) {}

    public function check(string $username, ?Authenticatable $for = null): Availability
    {
        $normalised = Str::lower(trim($username));

        foreach ($this->models() as $class) {
            if ($this->held($class, $normalised, $for)) {
                return Availability::Taken;
            }
        }

        if ($this->history->heldByAnother($normalised, $for)) {
            return Availability::Reserved;
        }

        // A handle that looks like one somebody holds, or just released, is that handle for the
        // purpose of impersonation. Needs a store that keeps skeletons; a custom store that does
        // not simply gets the exact-match behaviour it always had.
        if ($this->config->get('laranail.username.confusables.enabled', true) === true && $this->history instanceof UsernameReservations) {
            return $this->history->confusableWith(Confusables::skeleton($normalised), $for) ?? Availability::Available;
        }

        return Availability::Available;
    }

    /** @param class-string<UsernameHolder&Model> $class */
    private function held(string $class, string $username, ?Authenticatable $for): bool
    {
        $model = new $class;

        // A soft-deleted account keeps its handle, so the soft-delete scope is lifted when present.
        $query = $model->newQueryWithoutScope(SoftDeletingScope::class);

        if ($for instanceof Model && $for::class === $class && $for->exists) {
            $query->whereKeyNot($for->getKey());
        }

        $column = $model->getConnection()->getQueryGrammar()->wrap($model->qualifyColumn($model->usernameColumn()));

        return $query->where($model->getConnection()->raw('lower(' . $column . ')'), $username)->exists();
    }

    /** @return list<class-string<UsernameHolder&Model>> */
    private function models(): array
    {
        $configured = $this->config->get('laranail.username.models', []);
        $models = is_array($configured) ? $configured : [];

        if ($models === []) {
            $models = [$this->config->get('auth.providers.users.model')];
        }

        return array_values(array_filter($models, static fn (mixed $class): bool => is_string($class) && is_subclass_of($class, Model::class) && is_subclass_of($class, UsernameHolder::class)));
    }
}
