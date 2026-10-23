<?php

namespace App\Features\Notifications\Controllers\Admin;

use App\Events\NewNotification;
use App\Features\Auth\Actions\CreateMemberFromApprovedRegistrationAction;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\ProspectiveMemberRegistration;
use App\Models\Role;
use App\Models\TrainerApplication;
use App\Models\TrainerDetail;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = max((int) $request->integer('page', 1), 1);
        $perPage = min(max((int) $request->integer('per_page', 10), 1), 50);

        $pendingMembers = ProspectiveMemberRegistration::with('package')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($item) => [
                'id' => 'member_'.$item->id,
                'real_id' => $item->id,
                'type' => 'member',
                'name' => $item->full_name,
                'email' => $item->email,
                'plan' => $item->package?->name ?? 'Basic',
                'status' => $item->status,
                'created_at' => ($item->created_at ?? now())->toDateTimeString(),
            ]);

        $pendingTrainers = TrainerApplication::with('user')->orderByDesc('id')
            ->get()
            ->map(fn ($item) => [
                'id' => 'trainer_'.$item->id,
                'real_id' => $item->id,
                'type' => 'trainer',
                'name' => $item->user->full_name ?? 'Unknown Trainer',
                'email' => $item->user->email ?? '-',
                'specialty' => 'Fitness Specialist',
                'status' => $item->status,
                'created_at' => ($item->created_at ?? now())->toDateTimeString(),
            ]);

        $activeUsersCount = User::where('is_active', true)->count();

        $systemNotifs = collect([[
            'id' => 'system_active_users',
            'real_id' => 0,
            'type' => 'system',
            'name' => 'System Status',
            'email' => 'Total Active Accounts',
            'plan' => $activeUsersCount.' Active Accounts',
            'status' => 'info',
            'created_at' => now()->toDateTimeString(),
        ]]);

        $allNotifications = $pendingMembers
            ->concat($pendingTrainers)
            ->concat($systemNotifs)
            ->sortByDesc('created_at')
            ->values();

        $pageItems = $allNotifications
            ->forPage($page, $perPage)
            ->values();

        $paginated = new LengthAwarePaginator(
            $pageItems,
            $allNotifications->count(),
            $perPage,
            $page,
            ['path' => $request->url()]
        );

        return ApiResponse::success('Admin notifications loaded.', [
            'notifications' => $paginated->items(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
        ]);
    }

    public function approve(
        Request $request,
        string $id,
        CreateMemberFromApprovedRegistrationAction $createMemberAction
    ): JsonResponse {
        if (str_starts_with($id, 'member_')) {
            $realId = str_replace('member_', '', $id);
            $reg = ProspectiveMemberRegistration::find($realId);
            if ($reg) {
                if ($reg->status !== 'awaiting_admin_review') {
                    return ApiResponse::error('Registration is not in a state that can be approved.', [], 422);
                }

                if (! $reg->payment_proof_path) {
                    return ApiResponse::error('Payment proof is missing.', [], 422);
                }

                DB::transaction(function () use ($reg, $request, $createMemberAction) {
                    $createMemberAction->handle($reg);
                    $reg->update([
                        'status' => 'approved',
                        'admin_id' => $request->user()->id,
                        'approved_at' => now(),
                    ]);
                });

                return ApiResponse::success('Member registration approved.');
            }
        } elseif (str_starts_with($id, 'trainer_')) {
            $realId = str_replace('trainer_', '', $id);
            $app = TrainerApplication::with('user')->find($realId);
            if ($app) {
                if ($app->status === 'approved') {
                    return ApiResponse::error('Application already approved.', [], 422);
                }

                $notif = DB::transaction(function () use ($app, $request) {
                    $app->update([
                        'status' => 'approved',
                        'reviewed_at' => now(),
                        'reviewed_by_admin_id' => $request->user()->id,
                    ]);

                    TrainerDetail::query()->updateOrCreate(
                        ['user_id' => $app->user_id],
                        [
                            'specialization' => 'General Fitness',
                            'biography' => 'Approved Fitnez trainer.',
                            'experience_years' => 0,
                            'hourly_rate' => 0,
                            'base_price' => 0,
                            'avg_rating' => 0,
                        ]
                    );

                    $trainerRoleId = Role::query()->where('name', 'trainer')->value('id');
                    if ($trainerRoleId && $app->user) {
                        $app->user->update(['role_id' => $trainerRoleId]);
                    }

                    return Notification::create([
                        'user_id' => $app->user_id,
                        'title' => 'Trainer Application Approved',
                        'body' => 'Congratulations! Your trainer application has been approved. You can now access the Trainer Workspace.',
                        'notification_type' => 'trainer_application',
                        'is_read' => false,
                    ]);
                });

                try {
                    event(new NewNotification($notif));
                } catch (\Throwable $e) {
                    logger()->warning('Broadcast NewNotification failed: '.$e->getMessage());
                }

                return ApiResponse::success('Trainer application approved.');
            }
        }

        return ApiResponse::error('Registration/Application not found.', [], 404);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        if (str_starts_with($id, 'member_')) {
            $realId = str_replace('member_', '', $id);
            $reg = ProspectiveMemberRegistration::find($realId);
            if ($reg) {
                if (! in_array($reg->status, ['awaiting_admin_review', 'awaiting_payment'], true)) {
                    return ApiResponse::error('Registration cannot be rejected in its current status.', [], 422);
                }

                $reg->update([
                    'status' => 'rejected',
                    'admin_id' => $request->user()->id,
                    'rejected_at' => now(),
                ]);

                return ApiResponse::success('Member registration rejected.');
            }
        } elseif (str_starts_with($id, 'trainer_')) {
            $realId = str_replace('trainer_', '', $id);
            $app = TrainerApplication::find($realId);
            if ($app) {
                if ($app->status === 'approved') {
                    return ApiResponse::error('Approved trainer applications cannot be rejected.', [], 422);
                }

                $app->update([
                    'status' => 'rejected',
                    'reviewed_at' => now(),
                    'reviewed_by_admin_id' => $request->user()->id,
                ]);

                return ApiResponse::success('Trainer application rejected.');
            }
        }

        return ApiResponse::error('Registration/Application not found.', [], 404);
    }
}
