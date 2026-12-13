<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Worker;

use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\WorkerValidity;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkerIndexController
{
    use ValidatesWebRequests;

    public const int TAKE = 50;

    /**
     * Render the worker management page.
     */
    public function __invoke(Request $request): Response
    {
        $admin = User::mustAuth();
        $validity = WorkerValidity::inject($admin->getKey());

        $validated = $this->validateRequest($request, [
            'search' => $validity->search()->nullable()->toArray(),
            'status' => $validity->status()->nullable()->toArray(),
        ]);

        $search = $validated->assertNullableString('search') ?? '';
        $status = $validated->assertNullableString('status') ?? 'active';

        $baseQuery = Worker::query();
        Worker::scopeForUser($baseQuery, $admin);
        if ($status === 'active') {
            Worker::scopeActive($baseQuery);
        } elseif ($status === 'archived') {
            Worker::scopeArchived($baseQuery);
        }
        $query = Worker::querySelect($baseQuery)->orderBy('last_name')->orderBy('first_name');

        if ($search !== '') {
            Worker::scopeSearch($query, $search);
        }

        $paginator = $query->orderBy('id')->paginate(self::TAKE);
        $rows = $paginator->getCollection()->map(static function (Worker $worker): array {
            return [
                'id' => $worker->getKey(),
                'first_name' => $worker->getFirstName(),
                'last_name' => $worker->getLastName(),
                'color' => $worker->getCalendarColor(),
                'hourly_rate' => $worker->getHourlyRate(),
                'attendance_rating_enabled' => $worker->isAttendanceRatingEnabled(),
                'archived' => $worker->isArchived(),
            ];
        })->all();

        return Inertia::render('workers/Index', [
            'workers' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'search' => $search,
            'status' => $status,
        ]);
    }
}
