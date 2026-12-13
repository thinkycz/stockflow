<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\User;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Typer;

class UserIndexController
{
    public const int TAKE = 50;

    /**
     * Render the user management page.
     */
    public function __invoke(Request $request): Response
    {
        $admin = User::mustAuth();

        $query = User::query();
        User::scopeForAdmin($query, $admin);
        $descending = $request->query('sort') === 'desc';
        $query->orderBy('is_admin', 'desc')->orderBy('email', $descending ? 'desc' : 'asc');

        $search = Typer::parseNullableString($request->query('search'));

        if ($search !== null && $search !== '') {
            $query->where(static function (Builder $query) use ($search): void {
                $query->where('email', 'like', '%' . $search . '%');
            });
        }

        $paginator = $query->orderBy('id')->paginate(self::TAKE);
        $stores = Store::query();
        Store::scopeForUser($stores, $admin);
        $storeNames = $stores->whereIn('id', $paginator->getCollection()->map(
            static fn(User $user): int|null => $user->getAssignedStoreId(),
        )->filter()->unique()->all())->pluck('name', 'id');

        $rows = $paginator->getCollection()->map(static function (User $user) use ($storeNames): array {
            return [
                'id' => $user->getKey(),
                'email' => $user->getEmail(),
                'is_admin' => $user->isAdmin(),
                'assigned_store_id' => $user->getAssignedStoreId(),
                'assigned_store_name' => $user->getAssignedStoreId() === null ? null : $storeNames->get($user->getAssignedStoreId()),
                'parent_user_id' => $user->getParentUserId(),
                'created_at' => $user->getCreatedAt()->toJSON(),
            ];
        })->all();

        return Inertia::render('users/Index', [
            'users' => $rows,
            'sort' => $descending ? 'desc' : 'asc',
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'search' => $search,
            ],
        ]);
    }
}
