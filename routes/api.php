<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Holiday\HolidayController;
use App\Http\Controllers\Api\Leave\LeaveController;
use App\Http\Controllers\Api\Expense\ExpenseController;
use App\Http\Controllers\Api\Announcement\AnnouncementController;
use App\Http\Controllers\Api\Attendance\AttendanceController;
use App\Http\Controllers\Api\FCM\FCMController;
use App\Http\Controllers\Api\Notification\NotificationController;
use App\Http\Controllers\Api\Payroll\PayrollController;
use App\Http\Controllers\Api\Shift\ShiftController;
use App\Http\Controllers\Api\User\UserController;
use App\Http\Controllers\Api\Project\ProjectController;
use App\Http\Controllers\Api\Task\TaskController;
use App\Http\Controllers\Api\Attendance\LocationTrackingController;
use App\Http\Controllers\Api\Attendance\RequestController;
use App\Http\Controllers\Api\Attendance\OvertimeController;
use App\Http\Controllers\Api\Mom\MeetingController;
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Controllers\Api\Offboarding\OffboardingController;
use App\Http\Controllers\Api\Performance\PerformanceController as ApiPerformanceController;

use App\Http\Controllers\AI\AnnoucementController as AIAnnoucementController;
use App\Http\Controllers\AI\AttendanceController as AIAttendanceController;
use App\Http\Controllers\AI\AttendanceRegularizationController as AIAttendanceRegularizationController;
use App\Http\Controllers\AI\ExpenseController as AIExpenseController;
use App\Http\Controllers\AI\HolidayController as AIHolidayController;
use App\Http\Controllers\AI\LeaveController as AILeaveController;
use App\Http\Controllers\AI\ProjectController as AIProjectController;
use App\Http\Controllers\AI\ShiftController as AIShiftController;
use App\Http\Controllers\AI\TaskController as AITaskController;
use App\Http\Controllers\AI\TeamController as AITeamController;
use App\Http\Controllers\AI\ProfileController as AIProfileController;
use App\Http\Controllers\AI\AttendanceLocationController as AIAttendanceLocationController;
use App\Http\Controllers\AI\RequestController as AIRequestController;
use App\Http\Controllers\AI\AssetController as AIAssetController;
use App\Http\Controllers\AI\LoanController as AILoanController;
use App\Http\Controllers\AI\OvertimeController as AIOvertimeController;
use App\Http\Controllers\AI\PayrollController as AIPayrollController;
use App\Http\Controllers\AI\ApprovalController as AIApprovalController;
use App\Http\Controllers\AI\LeaveHistoryController as AILeaveHistoryController;
use App\Http\Controllers\AI\PerformanceController as AIPerformanceController;
use App\Http\Controllers\AI\PolicyController as AIPolicyController;
use App\Http\Controllers\AI\OffboardingController as AIOffboardingController;
use App\Http\Controllers\AI\MeetingController as AIMeetingController;
use App\Http\Controllers\AI\DailyReportController as AIDailyReportController;
use App\Http\Controllers\AI\OnboardingController as AIOnboardingController;
use App\Http\Controllers\AI\RecruitmentController as AIRecruitmentController;
use Illuminate\Support\Facades\Route;


// Platform maintenance status — public, no auth/tenant. Response shape is
// frozen (older mobile app versions read it). Managed in the Super Admin Panel.
Route::get('/maintenance', [\App\Http\Controllers\Api\MaintenanceController::class, 'show'])->name('api.maintenance');

Route::middleware('tenant')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    //forgot Password
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:login');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:login');
    Route::post('/send-otp', [AuthController::class, 'otp'])->middleware('throttle:otp-request');
    Route::post('/login-otp', [AuthController::class, 'login_otp'])->middleware('throttle:otp-verify');

    Route::middleware(['auth:api', 'singleLogin', 'hr.companies'])->group(function () {
        
        Route::get('/verify-token', function (Request $request) {
            // Return authenticated user info
            return response()->json([
                'status' => 'success',
                'user' => Auth::user()
            ]);
        });
        Route::any('/logout/{fcm_token?}', [AuthController::class, 'logout']);
        Route::get('/delete', [AuthController::class, 'delete']);
        Route::post('/fcm/token', [FCMController::class, 'storeToken']);
        Route::delete('/fcm/token', [FCMController::class, 'removeToken']);
        //face Registration
        Route::get('/user/face-registration', [AuthController::class, 'face_register']);

        //Logout
        Route::post('/logout', [AuthController::class, 'logout']);
       
        
        //Change Password
        Route::post('/change-password', [AuthController::class, 'changePassword']);

        // Plan gating: every module group below carries `feature:<key>` (same keys as the
        // web routes). A module the company's plan doesn't include answers 403
        // {success:false, code:'feature_disabled'}. GET /user/features tells the app up front.
        Route::get('/user/features', [UserController::class, 'features']);

        //holiday
        Route::get('/holiday', [HolidayController::class, 'index'])->middleware('feature:holiday');
        Route::get('/fetch-all-user', [UserController::class, 'allusers']);

        //User Profile
        Route::get('/user/profile', [UserController::class, 'index']);

        // Today's birthdays + work anniversaries in the company (any signed-in user; not plan-gated)
        Route::get('/user/celebrations/today', [\App\Http\Controllers\Api\User\CelebrationController::class, 'today']);

        // My Assets (2026-12-03): the employee's own assets + accept / return, same guards as the web My Assets page
        Route::prefix('my-assets')->middleware(['feature:asset_management', 'permission:assets,view'])->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\Asset\MyAssetController::class, 'index']);
            Route::get('/{id}', [\App\Http\Controllers\Api\Asset\MyAssetController::class, 'show'])->whereNumber('id');
            Route::post('/assignments/{id}/accept', [\App\Http\Controllers\Api\Asset\MyAssetController::class, 'accept'])->whereNumber('id');
            Route::post('/assignments/{id}/return', [\App\Http\Controllers\Api\Asset\MyAssetController::class, 'returnAsset'])->whereNumber('id');
        });

        //Leave
        Route::middleware('feature:leave_management')->group(function () {
            Route::get('/leave-type', [LeaveController::class, 'fetch_type']);
            Route::get('/view-leave', [LeaveController::class, 'view']);
            Route::post('/apply-leave', [LeaveController::class, 'store']);

            Route::get('/view-team-leave', [LeaveController::class, 'view_all'])->middleware('permission:leave,view');
            Route::get('/update-team-leave-status/{id}', [LeaveController::class, 'updateLeaveStatus'])->middleware('permission:leave,approve');
        });

        //Announcement
        Route::middleware('feature:announcements')->group(function () {
            Route::get('/view-announcement', [AnnouncementController::class, 'view']);
            Route::post('/create-announcement', [AnnouncementController::class, 'store']);
            Route::get('/all-announcement', [AnnouncementController::class, 'index']);
            Route::post('/acknowledge-announcement/{id}', [AnnouncementController::class, 'acknowledge']);
        });

        //Expense
        Route::middleware('feature:expense_management')->group(function () {
            Route::get('/expense-type', [ExpenseController::class, 'fetch_type']);
            Route::get('/view-expense', [ExpenseController::class, 'view']);
            Route::get('/view-expense-payments', [ExpenseController::class, 'payments']);
            Route::post('/withdraw-expense', [ExpenseController::class, 'withdraw']);
            Route::post('/create-expense', [ExpenseController::class, 'store']);

            Route::get('/view-team-expense', [ExpenseController::class, 'view_all']);
            Route::post('/team/expense-update', [ExpenseController::class, 'updateStatus']);
            // Multi-line claims (GRP-…): new endpoints; the lists above group claims only with ?group=1
            Route::get('/expense-details', [\App\Http\Controllers\Api\Expense\ExpenseClaimController::class, 'details']);
            Route::post('/team/expense-claim-decide', [\App\Http\Controllers\Api\Expense\ExpenseClaimController::class, 'decide']);
        });

        //Attendance
        Route::middleware('feature:attendance')->group(function () {
            Route::post('/user/attendance/clock-in', [\App\Http\Controllers\Api\Attendance\ClockController::class, 'clockIn']);
            Route::post('/user/attendance/clock-out', [\App\Http\Controllers\Api\Attendance\ClockController::class, 'clockOut']);
            Route::get('/user/attendance/history', [AttendanceController::class, 'history']);
            Route::get('/user/attendance/today', [AttendanceController::class, 'getAttendance']);
            Route::get('/user/attendance/today-locations', [\App\Http\Controllers\Api\Attendance\AttendanceTrackController::class, 'todayLocations']);
            Route::get('/user/attendance/punches', [AttendanceController::class, 'punchHistory']);
            Route::get('/user/attendance/current-session', [AttendanceController::class, 'currentSession']);
            // Half-day plan Phases 4 & 6: "fix this day", late waiver and short leave (new endpoints only).
            Route::controller(\App\Http\Controllers\Api\Attendance\DayFixController::class)->group(function () {
                Route::get('/user/attendance/day-fix-options', 'options');
                Route::get('/user/attendance/day-requests', 'index');
                Route::post('/user/attendance/day-requests', 'store');
                Route::post('/user/attendance/day-requests/{id}/cancel', 'cancel')->whereNumber('id');
                Route::get('/manager/attendance/day-requests', 'approvals');
                Route::post('/manager/attendance/day-requests/{id}/decision', 'decide')->whereNumber('id');
            });
        });

        // Location pings stay ungated: the tracking controllers already accept/skip per the
        // employee's own tracking switch, and a 403 here would make the app's background
        // sender retry forever.
        Route::post('/user/attendance/track', [\App\Http\Controllers\Api\Attendance\AttendanceTrackController::class, 'trackLocation'])->middleware('throttle:location-ingest');
        Route::post('/user/attendance/track-batch', [\App\Http\Controllers\Api\Attendance\AttendanceTrackController::class, 'trackBatch'])->middleware('throttle:location-ingest');
        Route::post('/location/status', [LocationTrackingController::class, 'locationStatus']);

        Route::middleware('feature:regularization')->group(function () {
            Route::post('/user/attendance/regularization', [\App\Http\Controllers\Api\Attendance\MobileRegularizationController::class, 'regularizationStore']);
            Route::get('/user/attendance/view-regularization', [\App\Http\Controllers\Api\Attendance\MobileRegularizationController::class, 'getMyRegularizations']);
            Route::get('/manager/attendance/view-regularization', [\App\Http\Controllers\Api\Attendance\MobileRegularizationController::class, 'getReporteesRegularizations']);
            Route::post('/manager/attendance/update-regularization-approval', [\App\Http\Controllers\Api\Attendance\MobileRegularizationController::class, 'regularizationApproval']);
        });

        //Performance (employee self-service — no team/manager endpoints here)
        Route::middleware('feature:kpi_performance')->group(function () {
            Route::get('/user/performance/summary', [ApiPerformanceController::class, 'summary']);
            Route::get('/user/performance/history', [ApiPerformanceController::class, 'history']);
            Route::get('/user/performance/daily', [ApiPerformanceController::class, 'daily']);
            Route::get('/user/performance/weekly', [ApiPerformanceController::class, 'weekly']);
            Route::get('/user/performance/daily-detail', [ApiPerformanceController::class, 'dailyDetail']);
            Route::get('/user/performance/review', [ApiPerformanceController::class, 'review']);
            Route::post('/user/performance/review/{id}/acknowledge', [ApiPerformanceController::class, 'acknowledgeReview']);
        });

        //shift plan
        Route::get('/user/shift/plan', [ShiftController::class, 'myShiftPlan'])->middleware('feature:fixed_shift,custom_shift');

        // Shift swaps / change requests (employee-wise shifts only)
        Route::middleware('feature:custom_shift')->controller(\App\Http\Controllers\Api\Shift\ShiftRequestController::class)->group(function () {
            Route::get('/user/shift/request-options', 'options');
            Route::get('/user/shift/requests', 'index');
            Route::get('/user/shift/requests/{id}', 'show')->whereNumber('id');
            Route::get('/user/shift/swap-candidates', 'candidates');
            Route::post('/user/shift/requests/preview', 'preview');
            Route::post('/user/shift/swap-request', 'storeSwap');
            Route::post('/user/shift/change-request', 'storeChange');
            Route::post('/user/shift/requests/{id}/respond', 'respond')->whereNumber('id');
            Route::post('/user/shift/requests/{id}/cancel', 'cancel')->whereNumber('id');
            Route::get('/manager/shift/requests', 'approvals');
            Route::post('/manager/shift/requests/{id}/decision', 'decide')->whereNumber('id');
        });

        // Sites & site visits (new endpoints; same rules as the web Site Visits page)
        Route::middleware('feature:site_management')->controller(\App\Http\Controllers\Api\Site\SiteVisitController::class)->group(function () {
            Route::get('/sites', 'sites')->middleware('permission:site_visits,create');
            Route::get('/site-visits/meta', 'meta')->middleware('permission:site_visits,view');
            Route::get('/site-visits/filter-options', 'filterOptions')->middleware('permission:site_visits,view');
            Route::get('/site-visits', 'index')->middleware('permission:site_visits,view');
            Route::get('/site-visits/{id}', 'show')->whereNumber('id')->middleware('permission:site_visits,view');
            Route::post('/site-visits', 'store')->middleware('permission:site_visits,create');
            Route::match(['post', 'put'], '/site-visits/{id}', 'update')->whereNumber('id')->middleware('permission:site_visits,edit');
            Route::middleware('permission:site_visits,view')->group(function () {
                Route::get('/manager/site-visits', 'teamIndex');
                Route::get('/manager/site-visits/day-wise', 'dayReport');
                Route::get('/manager/site-visits/monthly', 'monthlyReport');
                Route::get('/manager/site-visits/monthly/{userId}', 'employeeReport')->whereNumber('userId');
            });
        });

        // Comp-off and floating week-offs (new endpoints; same rules as the web Leave pages)
        Route::middleware('feature:leave_management')->group(function () {
            Route::controller(\App\Http\Controllers\Api\Leave\CompOffController::class)->group(function () {
                Route::get('/comp-off', 'index');
                Route::post('/comp-off', 'store');
                Route::post('/comp-off/{id}/cancel', 'cancel')->whereNumber('id');
                Route::get('/manager/comp-off', 'approvals');
                Route::post('/manager/comp-off/{id}/decision', 'decide')->whereNumber('id');
            });
            Route::controller(\App\Http\Controllers\Api\Leave\FloatingWeekOffController::class)->group(function () {
                Route::get('/floating-weekoffs', 'index');
                Route::get('/floating-weekoffs/check', 'check');
                Route::post('/floating-weekoffs', 'store');
                Route::post('/floating-weekoffs/{id}/cancel', 'cancel')->whereNumber('id');
                Route::get('/manager/floating-weekoffs', 'approvals');
                Route::post('/manager/floating-weekoffs/{id}/decision', 'decide')->whereNumber('id');
            });
        });

        //Payslip plan
        Route::middleware('feature:payroll')->group(function () {
            Route::get('/payslips', [PayrollController::class, 'getMyPayslips'])
                ->name('employee.payslips');
            Route::get('/payslip/{id}/check', [PayrollController::class, 'checkPayslipAvailability'])
                ->name('employee.payslip.check');
            Route::get('/payslip/{id}/summary', [PayrollController::class, 'getPayslipSummary'])
                ->name('employee.payslip.summary');
            Route::get('/payslip/{id}/view', [PayrollController::class, 'viewPayslip'])
                ->name('employee.payslip.view');
            Route::get('/payslip/{id}/download', [PayrollController::class, 'downloadPayslip'])
                ->name('employee.payslip.download');
            Route::get('/payslip/{id}/base64', [PayrollController::class, 'getPayslipBase64'])
                ->name('employee.payslip.base64');
        });

        //team plan
        Route::get('/user/team-view', [UserController::class, 'team']);
        Route::get('/user/team-profile/{id}', [UserController::class, 'getUserProfile']);

        //Project
        Route::middleware('feature:project_management')->group(function () {
            Route::get('/user/get-project', [ProjectController::class, 'userProject']);
            Route::get('/manager/get-project', [ProjectController::class, 'index']);
            Route::get('/project-show/{id}', [ProjectController::class, 'show']);
        });

        //Task Assign
        Route::middleware('feature:task_single,task_group')->group(function () {
            Route::post('/manager/task-assign', [TaskController::class, 'store']);
            Route::get('/manager/task/view-assign-by-me', [TaskController::class, 'tasksAssignedByMe']);
            Route::get('/task/view-assign-to-me', [TaskController::class, 'tasksAssignedToMe']);
            Route::post('/task/update-status', [TaskController::class, 'TaskUpdate']);
            Route::post('/manager/update-approval', [TaskController::class, 'TaskApproval']);
            Route::get('/task/view-detail/{taskId}', [TaskController::class, 'getTaskDetails']);
        });

        Route::post('/user/profile-update', [UserController::class, 'update']);

        Route::get('/get-country', [UserController::class, 'getCountry']);
        Route::get('/get-states', [UserController::class, 'getStates']);
        Route::get('/get-cities', [UserController::class, 'getCities']);

        Route::get('/user/location/tracks', [UserController::class, 'getUserLocationTracks']);

        Route::prefix('notifications')->group(function () {
            Route::get('/', [NotificationController::class, 'index']);
            Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
            Route::get('/read/{id}', [NotificationController::class, 'markAsRead']);
            Route::get('/read-all', [NotificationController::class, 'markAllAsRead']);
            Route::get('/destroy/{id}', [NotificationController::class, 'destroy']);
            Route::get('/destroy-all', [NotificationController::class, 'destroyAllRead']);
        });

        //Travel
        Route::middleware('feature:wfh_travel')->group(function () {
            Route::get('/request/type', [RequestController::class, 'type']);
            Route::get('/request/view', [RequestController::class, 'view']);
            Route::post('/request/store', [RequestController::class, 'store']);
            Route::post('/request/update/{id}', [RequestController::class, 'update']);
            Route::post('/request/cancel/{id}', [RequestController::class, 'cancel']);
            Route::get('/manager/request/view', [RequestController::class, 'view_all'])->middleware('permission:requests,view');
            Route::post('/manager/request/update-status', [RequestController::class, 'updateStatus'])->middleware('permission:requests,approve');
            Route::get('/request/detail/{id}', [RequestController::class, 'show']);
        });
        
        Route::prefix('overtime')->middleware('feature:overtime')->group(function () {
            // Employee routes
            Route::get('/requests', [OvertimeController::class, 'index']);
            Route::get('/requests/detail/{id}', [OvertimeController::class, 'show']);
            Route::post('/requests/store', [OvertimeController::class, 'store']);
            Route::post('/requests/update/{id}', [OvertimeController::class, 'update']);
            Route::get('/requests/delete/{id}', [OvertimeController::class, 'destroy']);

            // Admin/Manager routes
            Route::get('/pending-approvals', [OvertimeController::class, 'pendingApprovals']);
            Route::post('/approve/{id}', [OvertimeController::class, 'approve']);
            Route::post('/reject/{id}', [OvertimeController::class, 'reject']);
        });
        
        Route::prefix('meetings')->middleware('feature:meetings')->group(function () {
            Route::get('/', [MeetingController::class, 'index'])->middleware('permission:meetings,view');
            Route::get('/detail/{id}', [MeetingController::class, 'show'])->middleware('permission:meetings,view');
            Route::post('/store', [MeetingController::class, 'store'])->middleware('permission:meetings,create');
            Route::post('/update/{id}', [MeetingController::class, 'update'])->middleware('permission:meetings,edit');
            Route::post('/cancel/{id}', [MeetingController::class, 'cancel'])->middleware('permission:meetings,edit');
            Route::post('/complete/{id}', [MeetingController::class, 'complete'])->middleware('permission:meetings,edit');
            Route::post('/attendance/{id}', [MeetingController::class, 'updateAttendance'])->middleware('permission:meetings,view');
            Route::get('/mom-writer/meetings', [MeetingController::class, 'momWriterMeetings'])->middleware('permission:meetings,view');

        });
        
        Route::prefix('offboarding')->middleware('feature:offboarding')->group(function () {
            Route::get('/noticePeriode', [OffboardingController::class, 'noticePeriode']);
            Route::get('/my-requests', [OffboardingController::class, 'myRequests']);
            Route::get('/show', [OffboardingController::class, 'show']);
            Route::post('/store', [OffboardingController::class, 'store']);
            Route::post('/cancel/{id}', [OffboardingController::class, 'cancel']);
        });
        
        // Mobile admin app (Admin / HR): dashboard, team, reports — docs/api/10-mobile-admin.md.
        Route::prefix('admin')->middleware(['mobile.admin', 'role:admin,hr'])->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\Api\Admin\DashboardController::class, 'index']);

            Route::prefix('team')->middleware('permission:team,view')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Admin\TeamController::class, 'index']);
                Route::get('/filters', [\App\Http\Controllers\Api\Admin\TeamController::class, 'filters']);
                // Same endpoints as the web Team page (user_id + date; same validation, rules and audit).
                Route::get('/shift', [\App\Http\Controllers\Team\TeamController::class, 'getUserShift']);
                Route::post('/mark-attendance', [\App\Http\Controllers\Team\TeamController::class, 'markAttendance']);
                Route::post('/mark-attendance-bulk', [\App\Http\Controllers\Team\BulkAttendanceController::class, 'store']);
                // One member: profile + the month's attendance (summary + one row per day), ?month=YYYY-MM.
                Route::get('/{id}', [\App\Http\Controllers\Api\Admin\TeamController::class, 'show'])->whereNumber('id');
            });

            // Access per report = its web export route's role / feature / permission (ReportCatalog::denialReason).
            Route::prefix('reports')->group(function () {
                Route::get('/', [\App\Http\Controllers\Api\Admin\ReportController::class, 'index']);
                Route::get('/{key}', [\App\Http\Controllers\Api\Admin\ReportController::class, 'show']);
                Route::get('/{key}/download', [\App\Http\Controllers\Api\Admin\ReportController::class, 'download']);
            });
        });

        // AI assistant data feeds: each follows its own module key (my-profile / team are core).
        Route::prefix('ai')->group(function () {
            Route::get('/attendance-locations', [AIAttendanceLocationController::class, 'view_ai_all'])->middleware('feature:attendance');
            Route::get('/request', [AIRequestController::class, 'view_ai_all'])->middleware('feature:wfh_travel');
            Route::get('/attendance', [AIAttendanceController::class, 'view_ai_all'])->middleware('feature:attendance');
            Route::get('/attendance-summary', [AIAttendanceController::class, 'view_ai_summary'])->middleware('feature:attendance');
            Route::get('/my-profile', [AIProfileController::class, 'view_ai_all']);
            Route::get('/annuncement', [AIAnnoucementController::class, 'view_ai_all'])->middleware('feature:announcements');
            Route::get('/project', [AIProjectController::class, 'view_ai_all'])->middleware('feature:project_management');
            Route::get('/task', [AITaskController::class, 'view_ai_all'])->middleware('feature:task_single,task_group');
            Route::get('/expense', [AIExpenseController::class, 'view_ai_all'])->middleware('feature:expense_management');
            Route::get('/holiday', [AIHolidayController::class, 'view_ai_all'])->middleware('feature:holiday');
            Route::get('/shift-plan', [AIShiftController::class, 'view_ai_all'])->middleware('feature:fixed_shift,custom_shift');
            Route::get('/attendance-regularization', [AIAttendanceRegularizationController::class, 'view_ai_all'])->middleware('feature:regularization');
            Route::get('/team', [AITeamController::class, 'view_ai_all']);
            Route::get('/leave', [AILeaveController::class, 'view_ai_all'])->middleware('feature:leave_management');
            Route::get('/asset', [AIAssetController::class, 'view_ai_all'])->middleware('feature:asset_management');
            Route::get('/loan', [AILoanController::class, 'view_ai_all'])->middleware('feature:loan_management');
            Route::get('/performance', [AIPerformanceController::class, 'view_ai_all'])->middleware('feature:kpi_performance');
            Route::get('/policy', [AIPolicyController::class, 'view_ai_all']);
            Route::get('/offboarding', [AIOffboardingController::class, 'view_ai_all'])->middleware('feature:offboarding');
            Route::get('/meeting', [AIMeetingController::class, 'view_ai_all'])->middleware('feature:meetings');
            // daily_reports rows are the per-day work reports of a WFH / travel request (the
            // `daily_reports` plan feature is the Reports section, not these).
            Route::get('/daily-report', [AIDailyReportController::class, 'view_ai_all'])->middleware('feature:wfh_travel');
            Route::get('/onboarding', [AIOnboardingController::class, 'view_ai_all'])->middleware('feature:onboarding');
            Route::get('/recruitment', [AIRecruitmentController::class, 'view_ai_all'])->middleware('feature:recruitment');
            Route::get('/overtime', [AIOvertimeController::class, 'view_ai_all'])->middleware('feature:overtime');
            Route::get('/payroll', [AIPayrollController::class, 'view_ai_all'])->middleware('feature:payroll');
            Route::get('/leave-history', [AILeaveHistoryController::class, 'view_ai_all'])->middleware('feature:leave_management');
            // Each module inside is checked against its own feature + approve permission.
            Route::get('/approvals', [AIApprovalController::class, 'view_ai_all']);
        });
        
        Route::prefix('loan')->middleware('feature:loan_management')->group(function () {
            Route::get('/categories', [LoanController::class, 'fetch_category']);
            Route::get('/advance-limit', [LoanController::class, 'advanceLimit']);
            Route::post('/store', [LoanController::class, 'store']);
            Route::get('/show/{id}', [LoanController::class, 'show']);
            Route::get('/view', [LoanController::class, 'index']);
        });
    });
});



// Biometric-terminal integration: the SBXPC bridge posts punches to
// POST /api/v1/biometric/punches (key-authenticated, see routes/api_v1.php).
