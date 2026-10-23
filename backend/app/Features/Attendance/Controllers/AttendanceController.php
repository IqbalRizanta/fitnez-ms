<?php

namespace App\Features\Attendance\Controllers;

use App\Events\AttendanceChecked;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\TrainerBooking;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function checkIn(Request $request)
    {
        $data = $request->validate([
            'booking_id' => 'nullable|integer|exists:trainer_bookings,id',
            'attendance_type' => 'nullable|string|in:member_checkin,member_check_in,trainer_checkin,trainer_check_in,class_attendance',
        ]);

        $userId = (int) $request->user()->id;

        if (! empty($data['booking_id'])) {
            $ownsBooking = TrainerBooking::query()
                ->where('id', $data['booking_id'])
                ->where(function ($q) use ($userId) {
                    $q->where('member_id', $userId)->orWhere('trainer_id', $userId);
                })
                ->exists();

            if (! $ownsBooking) {
                return ApiResponse::error('You are not authorized to check in with this booking.', [], 403);
            }
        }

        $existing = Attendance::query()
            ->where('user_id', $userId)
            ->whereNull('check_out_time')
            ->latest('check_in_time')
            ->first();

        if ($existing) {
            return ApiResponse::error('You have already checked in. Please check out first.', [], 422);
        }

        $type = $data['attendance_type'] ?? 'member_checkin';
        if ($type === 'member_check_in') {
            $type = 'member_checkin';
        } elseif ($type === 'trainer_check_in') {
            $type = 'trainer_checkin';
        }

        if ($type === 'trainer_checkin' && ! $request->user()->canAccessTrainerWorkspace()) {
            $type = 'member_checkin';
        }

        $attendance = Attendance::create([
            'user_id' => $userId,
            'check_in_time' => now(),
            'attendance_type' => $type,
            'booking_id' => $data['booking_id'] ?? null,
        ]);

        AttendanceChecked::dispatch($attendance, 'checkin');

        return ApiResponse::success('Check-in successful.', $attendance, 201);
    }

    public function checkOut(Request $request)
    {
        $attendance = Attendance::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('check_out_time')
            ->latest('check_in_time')
            ->first();

        if (! $attendance) {
            return ApiResponse::error('No active check-in found.', [], 404);
        }

        $attendance->update(['check_out_time' => now()]);

        AttendanceChecked::dispatch($attendance, 'checkout');

        return ApiResponse::success('Check-out successful.', $attendance);
    }

    public function myHistory(Request $request)
    {
        $attendances = Attendance::query()
            ->where('user_id', $request->user()->id)
            ->with('booking')
            ->orderByDesc('check_in_time')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success('Attendance history loaded.', $attendances);
    }
}
