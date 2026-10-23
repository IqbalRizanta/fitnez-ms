<?php

namespace App\Features\Schedule\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TrainerBooking;
use App\Shared\Requests\Admin\IndexTableRequest;
use App\Shared\Requests\Admin\StoreScheduleRequest;
use App\Shared\Requests\Admin\UpdateScheduleRequest;
use App\Support\ApiResponse;
use App\Support\RequiresConfirmation;
use App\Support\SearchTerm;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ScheduleManagementController extends Controller
{
    public function index(IndexTableRequest $request)
    {
        $data = $request->validated();
        $search = SearchTerm::contains($data['search'] ?? null);

        $schedules = TrainerBooking::query()
            ->with(['member.role', 'trainer.role'])
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('member_notes', 'ilike', $search)
                        ->orWhere('session_time', 'ilike', $search)
                        ->orWhereHas('member', fn ($memberQuery) => $memberQuery->where('full_name', 'ilike', $search))
                        ->orWhereHas('trainer', fn ($trainerQuery) => $trainerQuery->where('full_name', 'ilike', $search));
                });
            })
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::success('Schedules loaded.', $schedules);
    }

    public function store(StoreScheduleRequest $request)
    {
        $data = $this->normalizeSchedulePayload($request->validated());
        $data['status'] = $data['status'] ?? TrainerBooking::STATUS_PENDING;
        $data['sessions_per_week'] = (int) ($data['sessions_per_week'] ?? 3);
        $data['session_days'] = $data['session_days'] ?? ['monday', 'wednesday', 'friday'];
        $data['session_time'] = $data['session_time'] ?? '09:00';
        $data['total_sessions'] = (int) ($data['total_sessions'] ?? ($data['sessions_per_week'] * 4));
        $data['base_price_per_session'] = (float) ($data['base_price_per_session'] ?? 0);
        $data['member_price_per_session'] = (float) ($data['member_price_per_session'] ?? ($data['base_price_per_session'] * 1.5));
        $data['total_member_price'] = (float) ($data['total_member_price'] ?? ($data['member_price_per_session'] * $data['total_sessions']));
        $data['total_trainer_price'] = (float) ($data['total_trainer_price'] ?? ($data['base_price_per_session'] * $data['total_sessions']));

        $schedule = TrainerBooking::query()->create($data);

        return ApiResponse::success('Schedule created.', $schedule->load(['member', 'trainer']), 201);
    }

    public function update(UpdateScheduleRequest $request, TrainerBooking $schedule)
    {
        $data = $this->normalizeSchedulePayload($request->validated(), true);
        $schedule->update($data);

        return ApiResponse::success('Schedule updated.', $schedule->fresh(['member', 'trainer']));
    }

    public function destroy(Request $request, TrainerBooking $schedule)
    {
        if ($confirmation = RequiresConfirmation::check($request, 'delete_schedule', 'schedule #'.$schedule->id)) {
            return $confirmation;
        }

        $schedule->delete();

        return ApiResponse::success('Schedule deleted.');
    }

    private function normalizeSchedulePayload(array $data, bool $isUpdate = false): array
    {
        if (! isset($data['start_date']) && isset($data['scheduled_at'])) {
            $parsed = Carbon::parse($data['scheduled_at']);
            $data['start_date'] = $parsed->toDateString();
            $data['session_time'] = $data['session_time'] ?? $parsed->format('H:i');
        } elseif (! isset($data['start_date']) && isset($data['session_date'])) {
            $data['start_date'] = Carbon::parse($data['session_date'])->toDateString();
        }

        if (isset($data['start_date']) && ! isset($data['end_date']) && ! $isUpdate) {
            $data['end_date'] = Carbon::parse($data['start_date'])->addWeeks(4)->subDay()->toDateString();
        }

        if (! isset($data['member_notes']) && array_key_exists('notes', $data)) {
            $data['member_notes'] = $data['notes'];
        }

        unset($data['scheduled_at'], $data['session_date'], $data['notes']);

        return $data;
    }
}
