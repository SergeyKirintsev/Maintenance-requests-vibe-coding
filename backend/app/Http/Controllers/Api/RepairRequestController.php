<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RepairRequest;
use App\Models\RequestEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RepairRequestController extends Controller
{
    public function masters(Request $request): JsonResponse
    {
        if ($request->user()->role !== 'dispatcher') {
            return $this->error('FORBIDDEN', 'Dispatcher role required.', 403);
        }

        return response()->json([
            'data' => User::query()
                ->where('role', 'master')
                ->select(['id', 'name'])
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:new,assigned,in_progress,done,canceled'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sortBy' => ['nullable', 'string', 'in:id,client_name,status,created_at,updated_at'],
            'sortDir' => ['nullable', 'string', 'in:asc,desc'],
        ]);

        $status = $validated['status'] ?? null;
        $perPage = (int) ($validated['perPage'] ?? 10);
        $sortBy = $validated['sortBy'] ?? 'id';
        $sortDir = $validated['sortDir'] ?? 'desc';

        $query = RepairRequest::query()
            ->with('assignedMaster:id,name')
            ->orderBy($sortBy, $sortDir);

        if ($user->role === 'master') {
            $query->where('assigned_to', $user->id);
        }

        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $paginated = $query->paginate($perPage)->appends($request->query());

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'currentPage' => $paginated->currentPage(),
                'lastPage' => $paginated->lastPage(),
                'perPage' => $paginated->perPage(),
                'total' => $paginated->total(),
                'sortBy' => $sortBy,
                'sortDir' => $sortDir,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'clientName' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'problemText' => ['required', 'string'],
        ]);

        $ticket = RepairRequest::query()->create([
            'client_name' => $data['clientName'],
            'phone' => $data['phone'],
            'address' => $data['address'],
            'problem_text' => $data['problemText'],
            'status' => 'new',
            'assigned_to' => null,
        ]);

        $this->logEvent(
            $ticket,
            $request->user()->id,
            'created',
            null,
            $ticket->status,
            null
        );

        return response()->json(['data' => $ticket], 201);
    }

    public function assign(Request $request, RepairRequest $requestModel): JsonResponse
    {
        if ($request->user()->role !== 'dispatcher') {
            return $this->error('FORBIDDEN', 'Dispatcher role required.', 403);
        }

        $payload = $request->validate([
            'assignedTo' => ['required', 'integer', 'exists:users,id'],
        ]);

        $master = User::query()
            ->whereKey($payload['assignedTo'])
            ->where('role', 'master')
            ->first();

        if (! $master) {
            return $this->error('INVALID_MASTER', 'Assigned user must have master role.', 422);
        }

        $fromStatus = $requestModel->status;

        $requestModel->update([
            'assigned_to' => $master->id,
            'status' => 'assigned',
        ]);

        $this->logEvent(
            $requestModel->fresh(),
            $request->user()->id,
            'assigned',
            $fromStatus,
            'assigned',
            ['assignedTo' => $master->id]
        );

        return response()->json(['data' => $requestModel->fresh()]);
    }

    public function cancel(Request $request, RepairRequest $requestModel): JsonResponse
    {
        if ($request->user()->role !== 'dispatcher') {
            return $this->error('FORBIDDEN', 'Dispatcher role required.', 403);
        }

        if (in_array($requestModel->status, ['done', 'canceled'], true)) {
            return $this->error(
                'INVALID_STATUS_TRANSITION',
                'Request cannot be canceled from current status.',
                409
            );
        }

        $fromStatus = $requestModel->status;
        $requestModel->update(['status' => 'canceled']);

        $this->logEvent(
            $requestModel->fresh(),
            $request->user()->id,
            'canceled',
            $fromStatus,
            'canceled',
            null
        );

        return response()->json(['data' => $requestModel->fresh()]);
    }

    public function take(Request $request, RepairRequest $requestModel): JsonResponse
    {
        if ($request->user()->role !== 'master') {
            return $this->error('FORBIDDEN', 'Master role required.', 403);
        }

        $user = $request->user();

        // Atomic status transition prevents race between parallel requests.
        $updated = RepairRequest::query()
            ->whereKey($requestModel->id)
            ->where('status', 'assigned')
            ->where('assigned_to', $user->id)
            ->update([
                'status' => 'in_progress',
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            return $this->error(
                'REQUEST_ALREADY_TAKEN',
                'Request is already taken or not assigned to current master.',
                409
            );
        }

        $fresh = $requestModel->fresh();

        $this->logEvent(
            $fresh,
            $user->id,
            'taken_to_work',
            'assigned',
            'in_progress',
            null
        );

        return response()->json(['data' => $fresh]);
    }

    public function complete(Request $request, RepairRequest $requestModel): JsonResponse
    {
        if ($request->user()->role !== 'master') {
            return $this->error('FORBIDDEN', 'Master role required.', 403);
        }

        $user = $request->user();

        $updated = RepairRequest::query()
            ->whereKey($requestModel->id)
            ->where('status', 'in_progress')
            ->where('assigned_to', $user->id)
            ->update([
                'status' => 'done',
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            return $this->error(
                'INVALID_STATUS_TRANSITION',
                'Only in-progress request assigned to current master can be completed.',
                409
            );
        }

        $fresh = $requestModel->fresh();

        $this->logEvent(
            $fresh,
            $user->id,
            'completed',
            'in_progress',
            'done',
            null
        );

        return response()->json(['data' => $fresh]);
    }

    public function events(Request $request, RepairRequest $requestModel): JsonResponse
    {
        $user = $request->user();

        if (
            $user->role === 'master'
            && (int) $requestModel->assigned_to !== (int) $user->id
        ) {
            return $this->error('FORBIDDEN', 'Master can only view own requests.', 403);
        }

        return response()->json([
            'data' => RequestEvent::query()
                ->where('request_id', $requestModel->id)
                ->latest('id')
                ->get(),
        ]);
    }

    private function logEvent(
        RepairRequest $requestModel,
        ?int $actorId,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        ?array $payload
    ): void {
        RequestEvent::query()->create([
            'request_id' => $requestModel->id,
            'actor_user_id' => $actorId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
        ]);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'details' => null,
        ], $status);
    }
}
