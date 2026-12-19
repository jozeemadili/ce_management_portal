<?php

use App\Http\Controllers\API\Companies\CompaniesController;
use App\Http\Controllers\API\DashboardController;
use App\Http\Controllers\API\Church\ChurchManagementController;
use App\Http\Controllers\API\Church\MemberManagementController;
use App\Http\Controllers\API\Church\CellManagementController;
use App\Http\Controllers\API\Church\DepartmentManagementController;
use App\Http\Controllers\API\Pledges\PledgeCampaignController;
use App\Http\Controllers\API\Pledges\MyPledgesController;
use App\Http\Controllers\API\Pledges\PledgeManagementController;
use App\Http\Controllers\API\Pledges\PledgeContributionController;
use App\Http\Controllers\API\Pledges\PledgeDashboardController;
use App\Http\Controllers\API\Pledges\PledgeLiveController;
use App\Http\Controllers\API\Pledges\PledgeReportController;
use App\Http\Controllers\API\Pledges\PledgeSettingsController;
use App\Http\Controllers\API\Pledges\PledgeScanController;
use App\Http\Controllers\API\Programs\ProgramController;
use App\Http\Controllers\API\Programs\ProgramAttendanceController;
use App\Http\Controllers\API\Programs\MyProgramRegistrationController;
use App\Http\Controllers\API\Programs\ProgramQrController;
use App\Http\Controllers\API\Programs\ProgramPaymentController;
use App\Http\Controllers\API\Programs\NewSoulController;
use App\Http\Controllers\API\Programs\ProgramDashboardController;
use App\Http\Controllers\API\Programs\ProgramReportController;
use App\Http\Controllers\API\Programs\ProgramSettingsController;
use App\Http\Controllers\API\Programs\ProgramSmsTemplateController;
use App\Http\Controllers\API\Programs\ChurchServiceController;
use App\Http\Controllers\API\Church\InviteeController;
use App\Http\Controllers\API\Church\MemberTitleController;
use App\Http\Controllers\API\Church\DuplicateMemberController;
use App\Http\Controllers\NewSoulFeedbackController;
use App\Http\Controllers\SelfCheckInController;

use App\Http\Controllers\API\Auth\AccessControlController;
use App\Http\Controllers\API\Auth\PortalUsersController;
use App\Http\Controllers\API\Auth\MemberPasswordController;
use Illuminate\Support\Facades\Route;

// app/Http/Controllers/API/Church/ChurchManagementController.php


@include_once('admin_web.php');
// passwordHash


//Portal Users Auth
Route::get('/', [PortalUsersController::class, 'index'])->name('/');
Route::post('/portal/auth', [PortalUsersController::class, 'loginWeb'])->middleware('throttle:login');

Route::get('/portal/auth', [PortalUsersController::class, 'index'])->name('login');

Route::post('/forget-password', function(){
    return 'Upcoming Soon !';
})->name('forget-password');

Route::get('/how-to-use', [PortalUsersController::class, 'howToUse'])->name('how-to-use');

// Public pages for the Play Store listing
Route::get('/privacy-policy', [\App\Http\Controllers\PublicPagesController::class, 'privacy'])->name('public.privacy');
Route::get('/delete-account', [\App\Http\Controllers\PublicPagesController::class, 'deleteAccount'])->name('public.delete-account');

// Self check-in from a printed program QR poster (public, rate-limited)
// (/checkin/{token} for a program, /checkin/{token}/{church} for a church service)
Route::get('/checkin/{token}', [SelfCheckInController::class, 'show'])->name('self-checkin.show');
Route::get('/checkin/{token}/{church}', [SelfCheckInController::class, 'show'])->whereNumber('church')->name('self-checkin.church');
Route::middleware('throttle:self-checkin')->group(function () {
    Route::post('/checkin/{token}/new', [SelfCheckInController::class, 'register']);
    Route::post('/checkin/{token}/brought', [SelfCheckInController::class, 'brought']);
    Route::post('/checkin/{token}/{church}/brought', [SelfCheckInController::class, 'brought'])->whereNumber('church');
    Route::post('/checkin/{token}/{church}/new', [SelfCheckInController::class, 'register'])->whereNumber('church');
    Route::post('/checkin/{token}', [SelfCheckInController::class, 'identify']);
    Route::post('/checkin/{token}/{church}', [SelfCheckInController::class, 'identify'])->whereNumber('church');
});

// New soul testimony / feedback - link sent by SMS after a church service (public)
Route::get('/feedback/{token}', [NewSoulFeedbackController::class, 'show'])->name('feedback.show');
Route::post('/feedback/{token}', [NewSoulFeedbackController::class, 'store'])->middleware('throttle:10,1')->name('feedback.store');

// Member passwords (two-segment URLs so they are not caught by the "/{id}" route below)
Route::get('/password/forgot', [MemberPasswordController::class, 'showForgot'])->name('password.forgot');
Route::post('/password/forgot', [MemberPasswordController::class, 'checkForgot'])->middleware('throttle:password-reset')->name('password.forgot.check');
Route::post('/password/forgot/resend', [MemberPasswordController::class, 'resendCode'])->middleware('throttle:password-reset')->name('password.forgot.resend');
Route::get('/password/reset', [MemberPasswordController::class, 'showReset'])->name('password.reset');
Route::post('/password/reset', [MemberPasswordController::class, 'saveReset'])->middleware('throttle:password-reset')->name('password.reset.save');
Route::middleware('auth')->group(function () {
    Route::get('/password/set', [MemberPasswordController::class, 'showFirstChange'])->name('password.first-change');
    Route::post('/password/set', [MemberPasswordController::class, 'saveFirstChange'])->name('password.first-change.save');
});
Route::get('/{id}',[InvoiceController::class, 'download'])->name('free-quotation-download');

Route::group(['prefix' => 'v1/','middleware' => ['auth', 'password.changed', 'menu.access']], function()
{
    Route::get('logout',[PortalUsersController::class, 'logout'])->name('logout');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('home');
    Route::view('summary', 'admin.dashboard.general_summary')->name('general');
    Route::get('my-souls', [\App\Http\Controllers\API\Church\MySoulsController::class, 'index'])->name('my-souls.index');
    Route::post('my-souls', [\App\Http\Controllers\API\Church\MySoulsController::class, 'store'])->name('my-souls.store');
    Route::get('souls-map', [\App\Http\Controllers\API\Church\SoulsMapController::class, 'index'])->name('souls-map.index');
    Route::get('souls/{member}/photo', [\App\Http\Controllers\API\Church\SoulsMapController::class, 'photo'])->name('souls.photo');

    // Communication
    Route::get('communication/general-sms', [\App\Http\Controllers\API\Communication\GeneralSmsController::class, 'index'])->name('general-sms.index');
    Route::post('communication/general-sms/preview', [\App\Http\Controllers\API\Communication\GeneralSmsController::class, 'preview'])->name('general-sms.preview');
    Route::post('communication/general-sms', [\App\Http\Controllers\API\Communication\GeneralSmsController::class, 'store'])->name('general-sms.store');
    Route::get('communication/general-sms/{broadcast}', [\App\Http\Controllers\API\Communication\GeneralSmsController::class, 'show'])->name('general-sms.show');
    Route::post('communication/general-sms/{broadcast}/check', [\App\Http\Controllers\API\Communication\GeneralSmsController::class, 'check'])->name('general-sms.check');
    Route::get('communication/birthdays', [\App\Http\Controllers\API\Communication\BirthdaysController::class, 'index'])->name('birthdays.index');
    Route::post('communication/birthdays/send', [\App\Http\Controllers\API\Communication\BirthdaysController::class, 'send'])->name('birthdays.send');
    Route::post('communication/birthdays/settings', [\App\Http\Controllers\API\Communication\BirthdaysController::class, 'settings'])->name('birthdays.settings');
    Route::get('communication/sms-reminders', [\App\Http\Controllers\API\Communication\SmsRemindersController::class, 'index'])->name('sms-reminders.index');
    
    //Security
    // Route::get('church/management', [ChurchManagementController::class, 'get'])->name('church-management');
    Route::get('churches/management', [ChurchManagementController::class, 'index'])->name('churches-management');
    Route::get('churches/export', [ChurchManagementController::class, 'export'])->name('churches-export');
    Route::post('/churches/store', [ChurchManagementController::class, 'store'])->name('churches-store');
    Route::post('/churches/{id}/update', [ChurchManagementController::class, 'update'])->name('churches-update');
    Route::post('/churches/{id}/deactivate', [ChurchManagementController::class, 'deactivate'])->name('churches-deactivate');
    Route::post('/churches/{id}/activate', [ChurchManagementController::class, 'activate'])->name('churches-activate');
    Route::post('churches/transfer', [ChurchManagementController::class, 'transfer'])->name('churches-transfer');
    Route::get('api/churches/by-designation/{designationId}',[ChurchManagementController::class, 'getByDesignation'])->name('churches.by.designation');
    Route::get('churches/tree',[ChurchManagementController::class, 'tree'])->name('churches.tree');
    Route::get('churches/{id}/transfer-history',[ChurchManagementController::class, 'transferHistory'])->name('churches.transfer.history');


    Route::get('member/management', [MemberManagementController::class, 'index'])->name('member.management');
    Route::get('member/export', [MemberManagementController::class, 'export'])->name('members-export');
    Route::get('member/import/template', [MemberManagementController::class, 'importTemplate'])->name('members.import.template');
    Route::post('member/import/preview', [MemberManagementController::class, 'importPreview'])->name('members.import.preview');
    Route::post('member/import', [MemberManagementController::class, 'import'])->name('members.import');
    Route::put('/members/{member}', [MemberManagementController::class, 'update'])->name('members.update');


    Route::get('cell/management', [CellManagementController::class, 'index'])->name('cell.management');
    Route::get('cell/export', [CellManagementController::class, 'export'])->name('cells-export');
    Route::put('cells/{cell}', [CellManagementController::class, 'update'])->name('cells.update');
    Route::delete('cells/{cell}/members/{member}', [CellManagementController::class, 'removeMember'])->name('cells.members.remove');
    Route::get('cells/{cell}/candidates', [CellManagementController::class, 'candidates'])->name('cells.members.candidates');
    Route::post('cells/{cell}/members', [CellManagementController::class, 'addMember'])->name('cells.members.add');
    Route::post('cells/{cell}/members/{member}/role', [CellManagementController::class, 'setRole'])->name('cells.members.role');
    Route::post('cells/{cell}/members/{member}/move', [CellManagementController::class, 'moveMember'])->name('cells.members.move');

    Route::get('department/management', [DepartmentManagementController::class, 'index'])->name('department.management');
    Route::get('department/export', [DepartmentManagementController::class, 'export'])->name('departments-export');
    Route::put('departments/{department}', [DepartmentManagementController::class, 'update'])->name('departments.update');
    Route::delete('departments/{department}/members/{member}', [DepartmentManagementController::class, 'removeMember'])->name('departments.members.remove');
    Route::get('departments/{department}/candidates', [DepartmentManagementController::class, 'candidates'])->name('departments.members.candidates');
    Route::post('departments/{department}/members', [DepartmentManagementController::class, 'addMember'])->name('departments.members.add');
    Route::post('departments/{department}/members/{member}/role', [DepartmentManagementController::class, 'setRole'])->name('departments.members.role');
    Route::post('departments/{department}/members/{member}/move', [DepartmentManagementController::class, 'moveMember'])->name('departments.members.move');

    //Pledges - Campaigns
    Route::get('pledges/campaigns', [PledgeCampaignController::class, 'index'])->name('pledge-campaigns.index');
    Route::get('pledges/campaigns/export', [PledgeCampaignController::class, 'export'])->name('pledge-campaigns.export');
    Route::post('pledges/campaigns', [PledgeCampaignController::class, 'store'])->name('pledge-campaigns.store');
    Route::post('pledges/campaigns/{campaign}/update', [PledgeCampaignController::class, 'update'])->name('pledge-campaigns.update');
    Route::post('pledges/campaigns/{campaign}/status/{status}', [PledgeCampaignController::class, 'setStatus'])->name('pledge-campaigns.status');
    Route::get('pledges/campaigns/{campaign}', [PledgeCampaignController::class, 'show'])->name('pledge-campaigns.show');

    //Pledges - My Pledges (member self-service)
    Route::get('pledges/browse', [MyPledgesController::class, 'browse'])->name('my-pledges.browse');
    Route::post('pledges/make', [MyPledgesController::class, 'store'])->name('my-pledges.store');
    Route::get('pledges/my', [MyPledgesController::class, 'index'])->name('my-pledges.index');
    Route::get('pledges/my/{pledge}', [MyPledgesController::class, 'show'])->name('my-pledges.show');
    Route::get('pledges/my/{pledge}/pdf', [MyPledgesController::class, 'downloadPdf'])->name('my-pledges.pdf');

    //Pledges - QR scan landing page
    Route::get('pledges/scan/{pledge}', [PledgeScanController::class, 'show'])->name('pledge-scan.show');

    //Pledges - Staff management / record on behalf
    Route::get('pledges/manage', [PledgeManagementController::class, 'index'])->name('pledge-management.index');
    Route::get('pledges/manage/export', [PledgeManagementController::class, 'export'])->name('pledge-management.export');
    Route::get('pledges/manage/search-members', [PledgeManagementController::class, 'searchMembers'])->name('pledge-management.search-members');
    Route::post('pledges/manage/create-member', [PledgeManagementController::class, 'createMember'])->name('pledge-management.create-member');
    Route::post('pledges/manage/record', [PledgeManagementController::class, 'recordOnBehalf'])->name('pledge-management.record');

    //Pledges - Contributions / Fulfillment
    Route::get('pledges/contributions', [PledgeContributionController::class, 'index'])->name('pledge-contributions.index');
    Route::get('pledges/contributions/export', [PledgeContributionController::class, 'export'])->name('pledge-contributions.export');
    Route::get('pledges/contributions/search-pledges', [PledgeContributionController::class, 'searchPledges'])->name('pledge-contributions.search-pledges');
    Route::post('pledges/contributions', [PledgeContributionController::class, 'store'])->name('pledge-contributions.store');

    //Pledges - Dashboard
    Route::get('pledges/dashboard', [PledgeDashboardController::class, 'index'])->name('pledges.dashboard');

    //Pledges - Live Presentation
    Route::get('pledges/live', [PledgeLiveController::class, 'select'])->name('pledge-live.select');
    Route::get('pledges/live/{campaign}', [PledgeLiveController::class, 'present'])->name('pledge-live.present');
    Route::get('pledges/live/{campaign}/data', [PledgeLiveController::class, 'data'])->name('pledge-live.data');
    Route::post('pledges/live/{campaign}/settings', [PledgeLiveController::class, 'updateSettings'])->name('pledge-live.settings');

    //Pledges - Reports
    Route::get('pledges/reports', [PledgeReportController::class, 'index'])->name('pledge-reports.index');
    Route::get('pledges/reports/staff-recorded', [PledgeReportController::class, 'staffRecorded'])->name('pledge-reports.staff-recorded');
    Route::get('pledges/reports/staff-recorded/export', [PledgeReportController::class, 'exportStaffRecorded'])->name('pledge-reports.staff-recorded.export');

    //Pledges - Settings
    Route::get('pledges/settings', [PledgeSettingsController::class, 'index'])->name('pledge-settings.index');

    //Programs & Attendance - Dashboard
    Route::get('programs-dashboard', [ProgramDashboardController::class, 'index'])->name('programs.dashboard');

    //Programs & Attendance - Programs
    Route::get('programs', [ProgramController::class, 'index'])->name('programs.index');
    Route::get('programs/export', [ProgramController::class, 'export'])->name('programs.export');

    //Programs & Attendance - My Registrations (member self-service)
    // NOTE: these single-segment GET routes must be registered before the
    // programs/{program} show route below, otherwise Laravel matches
    // "browse"/"my" as a {program} route-model-binding parameter and 404s.
    Route::get('programs/browse', [MyProgramRegistrationController::class, 'browse'])->name('my-programs.browse');
    Route::get('programs/browse/search-members', [MyProgramRegistrationController::class, 'searchMembers'])->name('my-programs.search-members');
    Route::get('programs/browse/visitor-template', [MyProgramRegistrationController::class, 'visitorTemplate'])->name('my-programs.visitor-template');
    Route::get('programs/my', [MyProgramRegistrationController::class, 'index'])->name('my-programs.index');
    Route::get('programs/my/{registration}', [MyProgramRegistrationController::class, 'show'])->name('my-programs.show');
    Route::get('programs/my/{registration}/pdf', [MyProgramRegistrationController::class, 'downloadPdf'])->name('my-programs.pdf');
    Route::post('programs/{program}/register', [MyProgramRegistrationController::class, 'store'])->name('my-programs.register');
    Route::post('programs/{program}/register/visitors/preview', [MyProgramRegistrationController::class, 'previewVisitors'])->name('my-programs.visitors.preview');
    Route::post('programs/{program}/register/visitors', [MyProgramRegistrationController::class, 'registerVisitors'])->name('my-programs.visitors.register');

    Route::post('programs', [ProgramController::class, 'store'])->name('programs.store');
    Route::post('programs/{program}/update', [ProgramController::class, 'update'])->name('programs.update');
    Route::post('programs/{program}/status/{status}', [ProgramController::class, 'setStatus'])->name('programs.status');
    Route::get('programs/{program}/delete-info', [ProgramController::class, 'deleteInfo'])->name('programs.delete-info');
    Route::post('programs/{program}/delete', [ProgramController::class, 'destroy'])->name('programs.destroy');
    Route::get('programs/{program}/checkin-poster', [SelfCheckInController::class, 'poster'])->name('programs.checkin-poster');
    Route::get('programs/{program}', [ProgramController::class, 'show'])->name('programs.show');

    //Programs & Attendance - Recurring Attendance Capture
    Route::get('programs/{program}/attendance', [ProgramAttendanceController::class, 'capture'])->name('program-attendance.capture');
    Route::post('programs/{program}/attendance', [ProgramAttendanceController::class, 'save'])->name('program-attendance.save');
    Route::post('programs/{program}/attendance/visitor', [ProgramAttendanceController::class, 'addVisitor'])->name('program-attendance.add-visitor');

    //Programs & Attendance - QR scan / check-in landing page
    Route::get('programs/scan/{registration}', [ProgramQrController::class, 'show'])->name('program-scan.show');
    Route::post('programs/scan/{registration}/check-in', [ProgramQrController::class, 'checkIn'])->name('program-scan.check-in');

    //Programs & Attendance - Registration payments (paid programs)
    Route::post('programs/registrations/{registration}/payments', [ProgramPaymentController::class, 'store'])->name('program-payments.store');
    Route::post('programs/my/{registration}/payments', [ProgramPaymentController::class, 'submit'])->name('program-payments.submit');
    Route::post('program-payments/{payment}/confirm', [ProgramPaymentController::class, 'confirm'])->name('program-payments.confirm');
    Route::post('program-payments/{payment}/reject', [ProgramPaymentController::class, 'reject'])->name('program-payments.reject');
    Route::get('program-payments/{payment}/proof', [ProgramPaymentController::class, 'proof'])->name('program-payments.proof');
    Route::get('program-payments', [ProgramPaymentController::class, 'index'])->name('program-payments.index');

    //Programs & Attendance - New Souls
    Route::get('new-souls', [NewSoulController::class, 'index'])->name('new-souls.index');
    Route::get('new-souls/dashboard', [NewSoulController::class, 'dashboard'])->name('new-souls.dashboard');
    Route::post('new-souls/{visitor}/status', [NewSoulController::class, 'updateStatus'])->name('new-souls.status');

    //Programs & Attendance - Reports
    Route::get('program-reports', [ProgramReportController::class, 'index'])->name('program-reports.index');
    Route::get('program-reports/registrations', [ProgramReportController::class, 'registrations'])->name('program-reports.registrations');
    Route::get('program-reports/registrations/export', [ProgramReportController::class, 'exportRegistrations'])->name('program-reports.registrations.export');
    Route::get('program-reports/attendance', [ProgramReportController::class, 'attendance'])->name('program-reports.attendance');
    Route::get('program-reports/attendance/export', [ProgramReportController::class, 'exportAttendance'])->name('program-reports.attendance.export');
    Route::get('program-reports/new-souls/export', [ProgramReportController::class, 'exportNewSouls'])->name('program-reports.new-souls.export');
    Route::get('programs/{program}/attendance-pdf', [ProgramReportController::class, 'pdfAttendance'])->name('program-reports.pdf-attendance');

    //Programs & Attendance - Settings
    Route::get('programs-settings', [ProgramSettingsController::class, 'index'])->name('program-settings.index');

    //Programs & Attendance - Church services (per-church times, check-in, dashboard)
    Route::get('services', [ChurchServiceController::class, 'index'])->name('services.index');
    Route::post('services/setup', [ChurchServiceController::class, 'setup'])->name('services.setup');
    Route::post('services/training', [ChurchServiceController::class, 'createTraining'])->name('services.training.create');
    Route::post('services/training/{program}/reset', [ChurchServiceController::class, 'resetTraining'])->name('services.training.reset');
    Route::post('services/training/{program}/remove', [ChurchServiceController::class, 'removeTraining'])->name('services.training.remove');
    Route::get('services/times', [ChurchServiceController::class, 'times'])->name('services.times');
    Route::post('services/times', [ChurchServiceController::class, 'saveTimes'])->name('services.times.save');
    Route::get('services/check-in', [ChurchServiceController::class, 'checkin'])->name('services.checkin');
    Route::get('services/check-in/{occurrence}/members', [ChurchServiceController::class, 'searchMembers'])->name('services.members');
    Route::post('services/check-in/{occurrence}/members/{member}', [ChurchServiceController::class, 'checkInMember'])->name('services.checkin.member');
    Route::post('services/check-in/{occurrence}/scan', [ChurchServiceController::class, 'scanCheckIn'])->name('services.checkin.scan');
    Route::post('services/check-in/{occurrence}/new-souls', [ChurchServiceController::class, 'addNewSouls'])->name('services.new-souls');
    Route::get('services/scan/{token}', [ChurchServiceController::class, 'scanLanding'])->name('services.scan');
    Route::get('services/dashboard', [ChurchServiceController::class, 'dashboard'])->name('services.dashboard');
    Route::post('services/occurrences/{occurrence}/followup-sms', [ChurchServiceController::class, 'sendFollowups'])->name('services.followup');
    Route::get('services/my-qr', [ChurchServiceController::class, 'myQr'])->name('services.my-qr');
    Route::get('services/occurrences/{occurrence}/report', [ChurchServiceController::class, 'report'])->name('services.report');
    Route::post('services/occurrences/{occurrence}/report/close', [ChurchServiceController::class, 'closeReport'])->name('services.report.close');
    Route::post('services/occurrences/{occurrence}/report/reopen', [ChurchServiceController::class, 'reopenReport'])->name('services.report.reopen');

    //Church Setup - New Invitees (new souls followed up by their church)
    //Church Setup - Duplicate members + extra phone numbers
    Route::get('duplicate-members', [DuplicateMemberController::class, 'index'])->name('duplicates.index');
    Route::post('duplicate-members/merge', [DuplicateMemberController::class, 'merge'])->name('duplicates.merge');
    Route::post('duplicate-members/ignore', [DuplicateMemberController::class, 'ignore'])->name('duplicates.ignore');
    Route::post('members/{member}/phones', [DuplicateMemberController::class, 'addPhone'])->name('members.phones.add');
    Route::post('members/{member}/phones/{phone}/delete', [DuplicateMemberController::class, 'removePhone'])->name('members.phones.remove');

    //Church Setup - Member titles (Brother, Sister, Deacon...)
    Route::get('member-titles', [MemberTitleController::class, 'index'])->name('member-titles.index');
    Route::post('member-titles', [MemberTitleController::class, 'store'])->name('member-titles.store');
    Route::post('member-titles/{title}/update', [MemberTitleController::class, 'update'])->name('member-titles.update');
    Route::post('member-titles/{title}/delete', [MemberTitleController::class, 'destroy'])->name('member-titles.destroy');

    Route::get('new-invitees', [InviteeController::class, 'index'])->name('invitees.index');
    Route::get('new-invitees/dashboard', [NewSoulController::class, 'dashboard'])->name('invitees.dashboard');
    Route::post('new-invitees/{invitee}/update', [InviteeController::class, 'update'])->name('invitees.update');
    Route::post('new-invitees/{invitee}/assign', [InviteeController::class, 'assign'])->name('invitees.assign');
    Route::post('new-invitees/{invitee}/make-member', [InviteeController::class, 'makeMember'])->name('invitees.make-member');
    Route::get('bible-classes', [\App\Http\Controllers\API\Church\BibleClassController::class, 'index'])->name('bible-classes.index');
    Route::post('bible-classes', [\App\Http\Controllers\API\Church\BibleClassController::class, 'store'])->name('bible-classes.store');
    Route::get('bible-classes/mine', [\App\Http\Controllers\API\Church\BibleClassController::class, 'mine'])->name('bible-classes.mine');
    Route::put('bible-classes/{class}', [\App\Http\Controllers\API\Church\BibleClassController::class, 'update'])->name('bible-classes.update');
    Route::post('bible-classes/{class}/status', [\App\Http\Controllers\API\Church\BibleClassController::class, 'status'])->name('bible-classes.status');
    Route::get('bible-classes/{class}/candidates', [\App\Http\Controllers\API\Church\BibleClassController::class, 'candidates'])->name('bible-classes.members.candidates');
    Route::post('bible-classes/{class}/members', [\App\Http\Controllers\API\Church\BibleClassController::class, 'addMember'])->name('bible-classes.members.add');
    Route::post('bible-classes/{class}/members/{member}/role', [\App\Http\Controllers\API\Church\BibleClassController::class, 'setRole'])->name('bible-classes.members.role');
    Route::post('bible-classes/{class}/members/{member}/move', [\App\Http\Controllers\API\Church\BibleClassController::class, 'moveMember'])->name('bible-classes.members.move');
    Route::delete('bible-classes/{class}/members/{member}', [\App\Http\Controllers\API\Church\BibleClassController::class, 'removeMember'])->name('bible-classes.members.remove');
    Route::post('bible-classes/{class}/students/{member}/progress', [\App\Http\Controllers\API\Church\BibleClassController::class, 'progress'])->name('bible-classes.progress');
    Route::get('cell-reports/mine', [\App\Http\Controllers\API\Church\CellReportController::class, 'mine'])->name('cell-reports.mine');
    Route::post('cell-reports', [\App\Http\Controllers\API\Church\CellReportController::class, 'store'])->name('cell-reports.store');
    Route::get('cell-reports', [\App\Http\Controllers\API\Church\CellReportController::class, 'index'])->name('cell-reports.index');
    Route::post('cell-reports/remind', [\App\Http\Controllers\API\Church\CellReportController::class, 'remind'])->name('cell-reports.remind');
    Route::get('cell-reports/{report}', [\App\Http\Controllers\API\Church\CellReportController::class, 'show'])->name('cell-reports.show');
    Route::get('cell-reports/{report}/edit', [\App\Http\Controllers\API\Church\CellReportController::class, 'edit'])->name('cell-reports.edit');
    Route::put('cell-reports/{report}', [\App\Http\Controllers\API\Church\CellReportController::class, 'update'])->name('cell-reports.update');
    Route::get('cell-reports/{report}/attachment', [\App\Http\Controllers\API\Church\CellReportController::class, 'attachment'])->name('cell-reports.attachment');
    Route::get('ministry-years', [\App\Http\Controllers\API\Church\MinistryYearController::class, 'index'])->name('ministry-years.index');
    Route::post('ministry-years', [\App\Http\Controllers\API\Church\MinistryYearController::class, 'store'])->name('ministry-years.store');
    Route::put('ministry-years/{year}', [\App\Http\Controllers\API\Church\MinistryYearController::class, 'update'])->name('ministry-years.update');
    Route::post('ministry-years/{year}/current', [\App\Http\Controllers\API\Church\MinistryYearController::class, 'makeCurrent'])->name('ministry-years.current');
    Route::post('ministry-years/{year}/close', [\App\Http\Controllers\API\Church\MinistryYearController::class, 'close'])->name('ministry-years.close');
    Route::delete('ministry-years/{year}', [\App\Http\Controllers\API\Church\MinistryYearController::class, 'destroy'])->name('ministry-years.destroy');
    Route::get('prayer-time', [\App\Http\Controllers\API\Evangelism\PrayerTimeController::class, 'index'])->name('prayer-time.index');
    Route::get('prayer-time/overview', [\App\Http\Controllers\API\Evangelism\PrayerTimeController::class, 'overview'])->name('prayer-time.overview');
    Route::post('prayer-time/start', [\App\Http\Controllers\API\Evangelism\PrayerTimeController::class, 'start'])->name('prayer-time.start');
    Route::post('prayer-time/{session}/finish', [\App\Http\Controllers\API\Evangelism\PrayerTimeController::class, 'finish'])->name('prayer-time.finish');
    Route::post('prayer-time/settings', [\App\Http\Controllers\API\Evangelism\PrayerTimeController::class, 'settings'])->name('prayer-time.settings');
    Route::get('prayer-room', [\App\Http\Controllers\API\Evangelism\PrayerRoomController::class, 'index'])->name('prayer-room.index');
    Route::get('prayer-room/candidates', [\App\Http\Controllers\API\Evangelism\PrayerRoomController::class, 'candidates'])->name('prayer-room.candidates');
    Route::post('prayer-room', [\App\Http\Controllers\API\Evangelism\PrayerRoomController::class, 'store'])->name('prayer-room.store');
    Route::post('prayer-room/{prayer}/prayed', [\App\Http\Controllers\API\Evangelism\PrayerRoomController::class, 'prayed'])->name('prayer-room.prayed');
    Route::post('prayer-room/{prayer}/status', [\App\Http\Controllers\API\Evangelism\PrayerRoomController::class, 'status'])->name('prayer-room.status');
    Route::get('new-invitees-removed', [InviteeController::class, 'removed'])->name('invitees.removed');
    Route::post('new-invitees/{invitee}/remove', [InviteeController::class, 'remove'])->name('invitees.remove');
    Route::post('new-invitees/{invitee}/restore', [InviteeController::class, 'restore'])->name('invitees.restore');

    //Programs & Attendance - SMS templates + reminder
    Route::get('programs-sms-templates', [ProgramSmsTemplateController::class, 'index'])->name('program-sms.index');
    Route::post('programs-sms-templates', [ProgramSmsTemplateController::class, 'store'])->name('program-sms.store');
    Route::post('programs-sms-templates/test', [ProgramSmsTemplateController::class, 'test'])->name('program-sms.test');
    Route::post('programs-sms-templates/{template}/update', [ProgramSmsTemplateController::class, 'update'])->name('program-sms.update');
    Route::post('programs-sms-templates/{template}/delete', [ProgramSmsTemplateController::class, 'destroy'])->name('program-sms.destroy');
    Route::post('programs/{program}/sms-reminder', [ProgramSmsTemplateController::class, 'remind'])->name('program-sms.remind');

    Route::post('pledges/settings/payment-methods', [PledgeSettingsController::class, 'storePaymentMethod'])->name('pledge-settings.payment-methods.store');
    Route::post('pledges/settings/payment-methods/{paymentMethod}/toggle', [PledgeSettingsController::class, 'togglePaymentMethod'])->name('pledge-settings.payment-methods.toggle');
    

    
    



    //Security - Access Control (menus per user)
    Route::get('security/access-control', [AccessControlController::class, 'index'])->name('access-control.index');
    Route::get('security/access-control/users', [AccessControlController::class, 'users'])->name('access-control.users');
    Route::post('security/access-control/{user}', [AccessControlController::class, 'save'])->name('access-control.save');
    Route::post('security/access-control/{user}/super-admin', [AccessControlController::class, 'superAdmin'])->name('access-control.super-admin');

    //Security
    Route::get('security/users', [PortalUsersController::class, 'get'])->name('portal-users');
    Route::post('security/users', [PortalUsersController::class, 'search'])->name('portal-users-search');
    Route::get('security/users/members', [PortalUsersController::class, 'memberCandidates'])->name('portal-users-members');
    Route::post('security/users/create-login', [PortalUsersController::class, 'createLogin'])->name('portal-users-create-login');
    Route::post('security/users/{user}/reset-password', [PortalUsersController::class, 'resetPassword'])->name('portal-users-reset');
    Route::post('security/users/{user}/status/{status}', [PortalUsersController::class, 'setStatus'])->name('portal-users-status');
    Route::get('security/users/profile', [PortalUsersController::class, 'profile'])->name('security-user-profile');
    Route::post('security/users/profile/birthday', [PortalUsersController::class, 'saveBirthday'])->name('my-birthday.save');
    Route::post('security/users/profile/change_password', [PortalUsersController::class, 'change_password'])->name('security-user-change_password');
    Route::post('security/users/add', [PortalUsersController::class, 'register'])->name('portal-users-add');
    Route::view('security/configurations', 'admin.security.configurations')->name('security-system-configurations');
    Route::view('security/configurations', 'admin.security.configurations')->name('security-system-configurations');
    Route::view('security/audit', 'admin.security.audit')->name('security-system-audit-trail');
    Route::get('security/users/profile/manage/{id}', [PortalUsersController::class, 'manageProfile'])->name('manage-user-profile');
    Route::get('security/product/profile/manage/{id}/{status}', [PortalUsersController::class, 'updateProdyctStatus'])->name('product-status-update');

       //Properties
    Route::view('properties/reports', 'admin.properties.reports')->name('properties-reports');
    
   
    

});
