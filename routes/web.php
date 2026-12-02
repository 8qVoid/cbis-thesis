<?php

use App\Http\Controllers\AccountDashboardController;
use App\Http\Controllers\AccountProfileController;
use App\Http\Controllers\AccountStatusController;
use App\Http\Controllers\Auth\DonorAuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\BloodBankLocationController;
use App\Http\Controllers\BloodInventoryController;
use App\Http\Controllers\BloodlettingRecordController;
use App\Http\Controllers\BloodReleaseController;
use App\Http\Controllers\BloodReservationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DonationRecordController;
use App\Http\Controllers\DonationScheduleController;
use App\Http\Controllers\DonorController;
use App\Http\Controllers\DonorDonationHistoryController;
use App\Http\Controllers\DonorEventRegistrationController;
use App\Http\Controllers\FacilityApplicationController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicPortalController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportRequestController;
use App\Http\Controllers\StaffProfileController;
use App\Http\Controllers\StaffUserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/portal');
Route::get('/portal', [PublicPortalController::class, 'index'])->name('public.index');
Route::redirect('/portal/events', '/portal/map')->name('public.events');
Route::get('/portal/map', [PublicPortalController::class, 'map'])->name('public.map');

Route::middleware('guest:web,donor')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

});

// A reset link must also open when the browser still has an active session.
Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
    ->middleware('throttle:password-email')->name('password.email');
Route::get('/reset-password/{accountType}/{token}', [ForgotPasswordController::class, 'edit'])
    ->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'update'])
    ->middleware('throttle:password-reset')->name('password.reset.update');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:verification-email')->name('verification.send');

    Route::middleware('public.verified')->group(function () {
        Route::post('/donors/{donor}/appointment', [\App\Http\Controllers\DonationAppointmentController::class, 'store'])->name('donor-appointments.store');
        Route::delete('/donation-appointments/{appointment}', [\App\Http\Controllers\DonationAppointmentController::class, 'cancel'])->name('donor-appointments.cancel');
        Route::patch('/donation-appointments/{appointment}/no-show', [\App\Http\Controllers\DonationAppointmentController::class, 'markNoShow'])->name('donor-appointments.no-show');
        Route::get('/account', AccountDashboardController::class)->name('account.dashboard');
        Route::get('/account/status', AccountStatusController::class)->name('account.status');
        Route::middleware('role:Blood Bank Staff')->group(function () {
            Route::get('/staff/profile', [StaffProfileController::class, 'edit'])->name('staff-profile.edit');
            Route::put('/staff/profile', [StaffProfileController::class, 'update'])->name('staff-profile.update');
        });
        Route::get('/account/profile', [AccountProfileController::class, 'details'])->name('account.details.edit');
        Route::put('/account/profile', [AccountProfileController::class, 'saveDetails'])->name('account.details.update');
        Route::get('/account/profile/identity-document', [AccountProfileController::class, 'identityDocument'])->name('account.identity-document.show');
        Route::get('/account/services', fn () => redirect()->route('account.details.edit'))->name('account.profile.edit');
        Route::put('/account/services', fn () => redirect()->route('account.details.edit'))->name('account.profile.update');
        Route::get('/reservations', [BloodReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/create', [BloodReservationController::class, 'create'])->name('reservations.create');
        Route::post('/reservations', [BloodReservationController::class, 'store'])->name('reservations.store');
        Route::get('/reservations/{reservation}', [BloodReservationController::class, 'show'])->name('reservations.show');
        Route::get('/reservations/{reservation}/documents/{document}', [BloodReservationController::class, 'document'])->name('reservations.documents.show');
        Route::patch('/reservations/{reservation}/review', [BloodReservationController::class, 'review'])->name('reservations.review');
    });
});

Route::prefix('donor')->group(function () {
    Route::middleware('guest:web,donor')->group(function () {
        Route::get('/login', fn () => redirect()->route('login'))->name('donor.login');
        Route::post('/login', fn () => redirect()->route('login'))->name('donor.login.store');
        Route::get('/register', [DonorAuthController::class, 'showRegister'])->name('donor.register');
        Route::post('/register', [DonorAuthController::class, 'register'])
            ->middleware('throttle:donor-register')
            ->name('donor.register.store');
    });

    Route::middleware(['auth', 'public.verified', 'role:Donor'])->group(function () {
        Route::get('/donation-request', [\App\Http\Controllers\DonationAppointmentController::class, 'createRequest'])->name('donor.donation-request.create');
        Route::post('/donation-request', [\App\Http\Controllers\DonationAppointmentController::class, 'requestAppointment'])->middleware('throttle:6,1')->name('donor.donation-request.store');
        Route::get('/interview', [\App\Http\Controllers\DonorInterviewController::class, 'create'])->name('donor.interview.create');
        Route::post('/interview', [\App\Http\Controllers\DonorInterviewController::class, 'store'])->middleware('throttle:6,1')->name('donor.interview.store');
        Route::get('/portal/profile', fn () => redirect()->route('account.dashboard'))->name('donor.portal.profile');
        Route::put('/portal/profile', fn () => redirect()->route('account.dashboard'))->name('donor.portal.profile.update');
        Route::get('/history', DonorDonationHistoryController::class)->name('donor.history');
        Route::get('/events', [DonorEventRegistrationController::class, 'index'])->name('donor.events.index');
        Route::get('/events/{donationSchedule}/join', [DonorEventRegistrationController::class, 'join'])->name('donor.events.join');
        Route::post('/events/{donationSchedule}/register', [DonorEventRegistrationController::class, 'store'])->name('donor.events.register');
        Route::delete('/events/{donationSchedule}/register', [DonorEventRegistrationController::class, 'destroy'])->name('donor.events.cancel');
    });
});

Route::post('/logout', [LoginController::class, 'destroy'])
    ->middleware('auth:web,donor')
    ->name('logout');

Route::middleware('auth:web,donor')->group(function () {
    Route::get('/change-password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/change-password', [PasswordController::class, 'update'])
        ->middleware('throttle:password-change')
        ->name('password.update');
});

Route::middleware(['auth', 'facility.access'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::resource('facilities', FacilityController::class)
        ->middleware('central.control');

    Route::get('/staff-users', [StaffUserController::class, 'index'])
        ->middleware('role_or_permission:Super Administrator|manage users')
        ->name('staff-users.index');
    Route::get('/staff-users/{staffUser}', [StaffUserController::class, 'show'])
        ->whereNumber('staffUser')
        ->middleware('role_or_permission:Super Administrator|manage users')
        ->name('staff-users.show');
    Route::get('/staff-users/create', [StaffUserController::class, 'create'])
        ->middleware(['role_or_permission:Super Administrator|manage users', 'facility.operator'])
        ->name('staff-users.create');
    Route::post('/staff-users', [StaffUserController::class, 'store'])
        ->middleware(['role_or_permission:Super Administrator|manage users', 'facility.operator'])
        ->name('staff-users.store');
    Route::patch('/staff-users/{staffUser}/status', [StaffUserController::class, 'updateStatus'])
        ->middleware(['role_or_permission:manage users', 'facility.operator'])
        ->name('staff-users.status');

    Route::get('/facility-applications', [FacilityApplicationController::class, 'index'])
        ->middleware('central.control')
        ->name('facility-applications.index');
    Route::get('/facility-applications/{facilityApplication}', [FacilityApplicationController::class, 'show'])
        ->middleware('central.control')
        ->name('facility-applications.show');
    Route::get('/facility-applications/{facilityApplication}/proof/{type}', [FacilityApplicationController::class, 'proof'])
        ->middleware('central.control')
        ->whereIn('type', ['legitimacy', 'doh'])
        ->name('facility-applications.proof');
    Route::put('/facility-applications/{facilityApplication}/review', [FacilityApplicationController::class, 'review'])
        ->middleware('central.control')
        ->name('facility-applications.review');

    Route::patch('/donors/{donor}/screening', [DonorController::class, 'screen'])
        ->middleware(['permission:manage donors', 'facility.operator'])->name('donors.screening');
    Route::resource('donors', DonorController::class)
        ->except(['index', 'show'])
        ->middleware(['permission:manage donors', 'facility.operator']);
    Route::resource('donors', DonorController::class)
        ->only(['index', 'show'])
        ->middleware('role_or_permission:manage donors|view limited donors|view detailed donors');

    Route::resource('donation-records', DonationRecordController::class)
        ->except(['index', 'show'])
        ->middleware(['permission:manage donation records', 'facility.operator']);
    Route::resource('donation-records', DonationRecordController::class)
        ->only(['index', 'show'])
        ->middleware('role_or_permission:Super Administrator|manage donation records');

    Route::resource('bloodletting-records', BloodlettingRecordController::class)
        ->except(['index', 'show'])
        ->middleware(['permission:manage bloodletting records', 'facility.operator']);
    Route::resource('bloodletting-records', BloodlettingRecordController::class)
        ->only(['index', 'show'])
        ->middleware('role_or_permission:Super Administrator|manage bloodletting records');

    Route::get('/blood-inventory/storage', [BloodInventoryController::class, 'storage'])
        ->middleware('role_or_permission:Super Administrator|view inventory|manage inventory')
        ->name('blood-inventory.storage');
    Route::resource('blood-inventory', BloodInventoryController::class)
        ->except(['index', 'show'])
        ->middleware(['permission:manage inventory', 'facility.operator']);
    Route::resource('blood-inventory', BloodInventoryController::class)
        ->only(['index', 'show'])
        ->middleware('role_or_permission:Super Administrator|view inventory|manage inventory');

    Route::resource('blood-releases', BloodReleaseController::class)
        ->only(['create', 'store'])
        ->middleware(['permission:manage blood releases', 'facility.operator']);
    Route::resource('blood-releases', BloodReleaseController::class)
        ->only(['index', 'show'])
        ->middleware('role_or_permission:Super Administrator|view blood releases|manage blood releases');

    Route::patch('/donation-schedules/{donationSchedule}/end', [DonationScheduleController::class, 'end'])
        ->middleware(['permission:manage schedules', 'facility.operator'])
        ->name('donation-schedules.end');
    Route::patch('/donation-schedules/{donationSchedule}/review', [DonationScheduleController::class, 'review'])
        ->middleware('permission:review activities')->name('donation-schedules.review');
    Route::resource('donation-schedules', DonationScheduleController::class)
        ->except(['index', 'show'])
        ->middleware(['permission:manage schedules', 'facility.operator']);
    Route::resource('donation-schedules', DonationScheduleController::class)
        ->only(['index', 'show'])
        ->middleware('role_or_permission:Quality Assurance Officer|manage schedules');

    Route::resource('blood-bank-locations', BloodBankLocationController::class)
        ->middleware('permission:manage locations');

    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('role_or_permission:view reports|request summaries')
        ->name('reports.index');

    Route::get('/reports/pdf', [ReportController::class, 'pdf'])
        ->middleware('permission:export reports')
        ->name('reports.pdf');

    Route::get('/reports/excel', [ReportController::class, 'excel'])
        ->middleware('permission:export reports')
        ->name('reports.excel');

    Route::post('/report-requests', [ReportRequestController::class, 'store'])
        ->middleware('permission:request summaries')
        ->name('report-requests.store');
    Route::get('/report-requests/{reportRequest}', [ReportRequestController::class, 'show'])
        ->middleware('role_or_permission:view reports|request summaries')
        ->name('report-requests.show');
    Route::post('/report-requests/{reportRequest}/review', [ReportRequestController::class, 'review'])
        ->middleware('permission:export reports')
        ->name('report-requests.review');
    Route::get('/report-requests/{reportRequest}/download/{format}', [ReportRequestController::class, 'download'])
        ->middleware('role_or_permission:view reports|request summaries')
        ->name('report-requests.download');

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware('role_or_permission:Quality Assurance Officer|Event Facilitator|Blood Bank Staff|Donor|Patient')
        ->name('notifications.index');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])
        ->middleware('role_or_permission:Quality Assurance Officer|Event Facilitator|Blood Bank Staff|Donor|Patient')
        ->name('notifications.open');
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])
        ->middleware('role_or_permission:Quality Assurance Officer|Event Facilitator|Blood Bank Staff|Donor|Patient')
        ->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->middleware('role_or_permission:Quality Assurance Officer|Event Facilitator|Blood Bank Staff|Donor|Patient')
        ->name('notifications.read-all');
});
