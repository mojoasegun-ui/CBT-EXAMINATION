<?php
declare(strict_types=1);

use ExamCore\Controllers\AccountController;
use ExamCore\Controllers\AnnouncementController;
use ExamCore\Controllers\PushController;
use ExamCore\Controllers\LegalController;
use ExamCore\Controllers\PasswordResetController;
use ExamCore\Controllers\AuthController;
use ExamCore\Controllers\BankController;
use ExamCore\Controllers\Console\ConsoleController;
use ExamCore\Controllers\Console\PlanController;
use ExamCore\Controllers\Console\SchoolController;
use ExamCore\Controllers\School\AcademicController;
use ExamCore\Controllers\School\ClassController;
use ExamCore\Controllers\School\RecordsController;
use ExamCore\Controllers\School\DashboardController;
use ExamCore\Controllers\School\ExamController;
use ExamCore\Controllers\School\SettingsController;
use ExamCore\Controllers\School\StudentController;
use ExamCore\Controllers\School\SubjectController;
use ExamCore\Controllers\School\TeacherController;
use ExamCore\Controllers\School\PaperController;
use ExamCore\Controllers\School\ResultController;
use ExamCore\Controllers\Student\ExamRoomController;
use ExamCore\Controllers\Student\ResultController as StudentResults;
use ExamCore\Controllers\VerifyController;
use ExamCore\Controllers\Student\PortalController as StudentPortal;
use ExamCore\Middleware\RequireRole;
use ExamCore\Controllers\SetupController;
use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Router;
use ExamCore\Middleware\Authenticate;
use ExamCore\Models\School;
use ExamCore\Models\User;
use ExamCore\Services\Auth\TwoFactorService;

/** Owner Console (/console), school portal (/school) and sign-in screens. */
return static function (Router $router, Container $container): void {
    $config = $container->get('config');
    $guard = $container->get(Guard::class);

    // ---- Sign-in -------------------------------------------------------------------
    $router->get('/console/login', [AuthController::class, 'consoleForm'], name: 'console.login');
    $router->post('/console/login', [AuthController::class, 'consoleLogin']);
    $router->get('/login', [AuthController::class, 'schoolForm'], name: 'login');
    $router->post('/login', [AuthController::class, 'schoolLogin']);
    $router->get('/login/choose', [AuthController::class, 'chooseForm']);
    $router->get('/privacy', [LegalController::class, 'privacy']);
    $router->get('/terms', [LegalController::class, 'terms']);
    $router->get('/get-started', [\ExamCore\Controllers\RegistrationController::class, 'form'], name: 'get-started');
    $router->post('/get-started', [\ExamCore\Controllers\RegistrationController::class, 'submit']);
    $router->post('/get-started/resend', [\ExamCore\Controllers\RegistrationController::class, 'resend']);
    $router->get('/get-started/sent', [\ExamCore\Controllers\RegistrationController::class, 'sent']);
    $router->get('/get-started/confirm/{token}', [\ExamCore\Controllers\RegistrationController::class, 'confirmForm']);
    $router->post('/get-started/confirm/{token}', [\ExamCore\Controllers\RegistrationController::class, 'confirm']);
    $router->get('/forgot-password', [PasswordResetController::class, 'forgotForm']);
    $router->post('/forgot-password', [PasswordResetController::class, 'forgotSend']);
    $router->get('/reset-password/{token}', [PasswordResetController::class, 'resetForm']);
    $router->post('/reset-password/{token}', [PasswordResetController::class, 'resetSave']);
    $router->post('/login/choose', [AuthController::class, 'choose']);
    $router->get('/login/two-factor', [AuthController::class, 'twoFactorForm']);
    $router->post('/login/two-factor', [AuthController::class, 'twoFactor']);
    $router->post('/logout', [AuthController::class, 'logout'], name: 'logout');
    $router->get('/setup', [SetupController::class, 'form']);
    $router->post('/setup', [SetupController::class, 'store']);

    // ---- Owner Console ---------------------------------------------------------------
    $owner = new Authenticate(
        $guard,
        [User::ROLE_OWNER],
        '/console/login',
        $container->get(TwoFactorService::class),
        (bool) ($config['app']['console_require_2fa'] ?? true),
    );
    // Question bank: identical pages for the school bank and the platform bank.
    $bankRoutes = static function (Router $router): void {
        $router->get('/bank', [BankController::class, 'index']);
        $router->get('/bank/create', [BankController::class, 'create']);
        $router->get('/bank/quick', [BankController::class, 'quickForm']);
        $router->post('/bank/quick', [BankController::class, 'quickStore']);
        $router->post('/bank', [BankController::class, 'store']);
        $router->get('/bank/import', [BankController::class, 'importForm']);
        $router->post('/bank/import', [BankController::class, 'import']);
        $router->get('/bank/import/template', [BankController::class, 'template']);
        $router->get('/bank/passages', [BankController::class, 'passages']);
        $router->post('/bank/passages', [BankController::class, 'savePassage']);
        $router->get('/bank/{id}', [BankController::class, 'edit']);
        $router->post('/bank/{id}', [BankController::class, 'update']);
        $router->post('/bank/{id}/status', [BankController::class, 'transition']);
        $router->post('/bank/{id}/delete', [BankController::class, 'delete']);
    };
    $router->group(['prefix' => '/console', 'middleware' => [$owner]], static function (Router $router) use ($bankRoutes): void {
        $router->post('/bank/practice/refresh', [BankController::class, 'practiceRefresh']);
        $bankRoutes($router);
        $router->get('/', [ConsoleController::class, 'dashboard'], name: 'console.dashboard');
        $router->get('/schools', [SchoolController::class, 'index'], name: 'console.schools');
        $router->get('/schools/create', [SchoolController::class, 'create']);
        $router->post('/schools', [SchoolController::class, 'store']);
        $router->get('/schools/{id}', [SchoolController::class, 'show']);
        $router->post('/schools/{id}', [SchoolController::class, 'update']);
        $router->post('/schools/{id}/logo', [SchoolController::class, 'logo']);
        $router->post('/schools/{id}/status', [SchoolController::class, 'status']);
        $router->post('/schools/{id}/reset-admin-password', [SchoolController::class, 'resetAdminPassword']);
        $router->post('/schools/{id}/impersonate', [SchoolController::class, 'impersonate']);
        $router->get('/plans', [PlanController::class, 'index']);
        $router->get('/payments', [\ExamCore\Controllers\Console\PaymentController::class, 'index']);
        $router->get('/payments/settings', [\ExamCore\Controllers\Console\PaymentController::class, 'settings']);
        $router->post('/payments/settings', [\ExamCore\Controllers\Console\PaymentController::class, 'saveSettings']);
        $router->post('/payments/{id}/approve', [\ExamCore\Controllers\Console\PaymentController::class, 'approve']);
        $router->post('/payments/{id}/reject', [\ExamCore\Controllers\Console\PaymentController::class, 'reject']);
        $router->get('/payments/{id}/proof', [\ExamCore\Controllers\Console\PaymentController::class, 'proof']);
        $router->post('/plans/{id}', [PlanController::class, 'update']);
        $router->get('/announcements', [AnnouncementController::class, 'index']);
        $router->post('/announcements', [AnnouncementController::class, 'store']);
        $router->post('/announcements/{id}/delete', [AnnouncementController::class, 'delete']);
        $router->get('/audit', [ConsoleController::class, 'audit']);
        $router->get('/branding', [\ExamCore\Controllers\Console\BrandingController::class, 'form']);
        $router->post('/branding', [\ExamCore\Controllers\Console\BrandingController::class, 'save']);
        $router->post('/branding/reset', [\ExamCore\Controllers\Console\BrandingController::class, 'reset']);
        $router->get('/flyer', [\ExamCore\Controllers\FlyerController::class, 'console']);
        $router->get('/guide', [\ExamCore\Controllers\Console\GuideController::class, 'index']);
        $router->get('/system', [ConsoleController::class, 'system']);
        $router->post('/system/backup', [ConsoleController::class, 'backup']);
        $router->get('/system/backups/{file}', [ConsoleController::class, 'downloadBackup']);
        $router->post('/system/migrate', [ConsoleController::class, 'migrate']);
        $router->post('/system/sessions', [ConsoleController::class, 'sessions']);
        $router->post('/system/jobs/{id}/retry', [ConsoleController::class, 'retryJob']);
        $router->post('/system/jobs/{id}/delete', [ConsoleController::class, 'deleteJob']);
        $router->get('/account/password', [AccountController::class, 'passwordForm']);
        $router->post('/account/password', [AccountController::class, 'password']);
        $router->get('/account/two-factor', [AccountController::class, 'twoFactorForm']);
        $router->post('/account/two-factor', [AccountController::class, 'enableTwoFactor']);
        $router->post('/account/two-factor/disable', [AccountController::class, 'disableTwoFactor']);
    });

    // ---- School portal -----------------------------------------------------------------
    $staff = new Authenticate($guard, User::STAFF_ROLES, '/login', schools: $container->get(School::class), area: 'school');
    $adminOnly = new RequireRole($guard, [User::ROLE_SCHOOL_ADMIN]);
    $router->group(['prefix' => '/school', 'middleware' => [$staff]], static function (Router $router) use ($adminOnly, $bankRoutes): void {
        $router->get('/', [DashboardController::class, 'index'], name: 'school.dashboard');
        $router->post('/stop-impersonating', [DashboardController::class, 'stopImpersonating']);
        $router->get('/announcements', [AnnouncementController::class, 'index']);
        $router->post('/announcements', [AnnouncementController::class, 'store']);
        $router->post('/announcements/{id}/delete', [AnnouncementController::class, 'delete']);
        $router->get('/my-classes', [TeacherController::class, 'mine']);
        // Score sheet: admins, subject teachers and form teachers (checked per class and subject in the controller).
        $router->get('/scores', [\ExamCore\Controllers\School\ScoreController::class, 'index']);
        $router->post('/scores', [\ExamCore\Controllers\School\ScoreController::class, 'save']);
        $router->get('/scores/template', [\ExamCore\Controllers\School\ScoreController::class, 'template']);
        $router->post('/scores/import', [\ExamCore\Controllers\School\ScoreController::class, 'import']);
        // Class report entries (attendance, ratings, class teacher's comments): form teachers for their classes, admins for all.
        $router->get('/class-report', [\ExamCore\Controllers\School\ReportEntryController::class, 'index']);
        $router->post('/class-report', [\ExamCore\Controllers\School\ReportEntryController::class, 'save']);
        $router->get('/records',[RecordsController::class, 'index']);
        $router->get('/records/{id}', [RecordsController::class, 'show']);
        $router->get('/records/{id}/print', [RecordsController::class, 'print']);
        $router->get('/records/{id}/export', [RecordsController::class, 'export']);
        $router->get('/exams', [ExamController::class, 'index']);
        $router->get('/exams/create', [ExamController::class, 'create']);
        // Answer-key paper tests (fixed paths before "/exams/{id}", which would otherwise capture them)
        $router->get('/exams/quick-paper', [\ExamCore\Controllers\School\KeyExamController::class, 'create']);
        $router->post('/exams/quick-paper', [\ExamCore\Controllers\School\KeyExamController::class, 'store']);
        $router->get('/exams/{id}/answer-key', [\ExamCore\Controllers\School\KeyExamController::class, 'edit']);
        $router->post('/exams/{id}/answer-key', [\ExamCore\Controllers\School\KeyExamController::class, 'update']);
        $router->post('/exams', [ExamController::class, 'store']);
        $router->get('/exams/{id}', [ExamController::class, 'show']);
        $router->get('/exams/{id}/edit', [ExamController::class, 'edit']);
        $router->post('/exams/{id}', [ExamController::class, 'update']);
        $router->post('/exams/{id}/action', [ExamController::class, 'action']);
        $router->get('/exams/{id}/paper', [PaperController::class, 'hub']);
        $router->post('/exams/{id}/paper/regenerate', [PaperController::class, 'regenerate']);
        $router->get('/exams/{id}/paper/print', [PaperController::class, 'printPaper']);
        $router->get('/exams/{id}/paper/key', [PaperController::class, 'key']);
        $router->get('/exams/{id}/paper/sheets', [PaperController::class, 'sheets']);
        $router->get('/exams/{id}/paper/scan', [PaperController::class, 'scanner']);
        $router->post('/exams/{id}/paper/scan', [PaperController::class, 'saveScan']);
        $router->get('/exams/{id}/paper/theory', [PaperController::class, 'theoryForm']);
        $router->post('/exams/{id}/paper/theory', [PaperController::class, 'saveTheory']);
        $router->get('/exams/{id}/paper/scans/{sitting}', [PaperController::class, 'scanImage']);
        $router->get('/exams/{id}/results', [ResultController::class, 'exam']);
        $router->get('/exams/{id}/results/export', [ResultController::class, 'examExport']);
        $router->get('/exams/{id}/slips', [ResultController::class, 'slips']);
        $router->get('/exams/{id}/monitor', [ExamController::class, 'monitor']);
        $router->get('/exams/{id}/monitor/data', [ExamController::class, 'monitorData']);
        $router->post('/exams/{id}/sittings/{sitting}', [ExamController::class, 'sitting']);
        $router->get('/exams/{id}/sittings/{sitting}', [ExamController::class, 'report']);
        $router->get('/exams/{id}/sittings/{sitting}/snapshots/{snap}', [ExamController::class, 'snapshotImage']);
        $router->get('/exams/{id}/papers/{paper}/questions', [ExamController::class, 'pick']);
        $router->post('/exams/{id}/papers/{paper}/questions', [ExamController::class, 'savePick']);
        // Fixed paths first: "/bank/platform" must not be captured by "/bank/{id}".
        $router->get('/bank/platform', [BankController::class, 'platform']);
        $router->post('/bank/platform/copy', [BankController::class, 'copy']);
        $bankRoutes($router);
        $router->get('/search', [SettingsController::class, 'search']);
        $router->get('/account/password', [AccountController::class, 'passwordForm']);
        $router->post('/account/password', [AccountController::class, 'password']);
        $router->get('/account/two-factor', [AccountController::class, 'twoFactorForm']);
        $router->post('/account/two-factor', [AccountController::class, 'enableTwoFactor']);
        $router->post('/account/two-factor/disable', [AccountController::class, 'disableTwoFactor']);

        // Administration: school admins only.
        $router->group(['middleware' => [$adminOnly]], static function (Router $router): void {
            $router->post('/quick-setup', [AcademicController::class, 'quickSetup']);
            $router->get('/academic', [AcademicController::class, 'calendar']);
            $router->post('/academic/sessions', [AcademicController::class, 'createSession']);
            $router->post('/academic/terms/{id}/current', [AcademicController::class, 'setCurrentTerm']);
            $router->post('/academic/terms/{id}/close', [AcademicController::class, 'closeTerm']);
            $router->get('/academic/rollover', [AcademicController::class, 'rolloverForm']);
            $router->post('/academic/rollover', [AcademicController::class, 'rollover']);
            $router->post('/academic/holidays', [AcademicController::class, 'addHoliday']);
            $router->post('/academic/holidays/{id}/delete', [AcademicController::class, 'deleteHoliday']);
            $router->post('/academic/terms/{id}', [AcademicController::class, 'updateTerm']);
            $router->get('/departments', [AcademicController::class, 'departments']);
            $router->post('/departments', [AcademicController::class, 'storeDepartment']);
            $router->post('/departments/{id}', [AcademicController::class, 'updateDepartment']);
            $router->post('/departments/{id}/delete', [AcademicController::class, 'deleteDepartment']);
            $router->get('/grading', [AcademicController::class, 'grading']);
            $router->post('/grading', [AcademicController::class, 'saveGrading']);
            $router->post('/grading/reset', [AcademicController::class, 'resetGrading']);

            $router->get('/classes', [ClassController::class, 'index']);
            $router->post('/classes', [ClassController::class, 'store']);
            $router->get('/modules/{key}', [\ExamCore\Controllers\School\ModuleController::class, 'show']);
            $router->get('/promotion', [\ExamCore\Controllers\School\PromotionController::class, 'index']);
            $router->post('/promotion/apply', [\ExamCore\Controllers\School\PromotionController::class, 'apply']);
            $router->post('/promotion/undo', [\ExamCore\Controllers\School\PromotionController::class, 'undo']);
            $router->get('/promotion/{id}', [\ExamCore\Controllers\School\PromotionController::class, 'classForm']);
            $router->post('/promotion/{id}', [\ExamCore\Controllers\School\PromotionController::class, 'save']);
            $router->get('/classes/promote', static fn () => \ExamCore\Core\Response::redirect(url('/school/promotion'), 301));
            $router->get('/classes/{id}', [ClassController::class, 'show']);
            $router->post('/classes/{id}', [ClassController::class, 'update']);
            $router->post('/classes/{id}/subjects', [ClassController::class, 'subjects']);
            $router->post('/classes/{id}/delete', [ClassController::class, 'delete']);

            $router->get('/subjects', [SubjectController::class, 'index']);
            $router->post('/subjects', [SubjectController::class, 'store']);
            $router->post('/subjects/{id}', [SubjectController::class, 'update']);

            $router->get('/teachers', [TeacherController::class, 'index']);
            $router->get('/teachers/create', [TeacherController::class, 'create']);
            $router->post('/teachers', [TeacherController::class, 'store']);
            $router->get('/teachers/{id}', [TeacherController::class, 'edit']);
            $router->post('/teachers/{id}', [TeacherController::class, 'update']);
            $router->post('/teachers/{id}/reset-password', [TeacherController::class, 'resetPassword']);
            $router->post('/teachers/{id}/toggle', [TeacherController::class, 'toggle']);

            $router->get('/students', [StudentController::class, 'index']);
            $router->get('/students/create', [StudentController::class, 'create']);
            $router->post('/students', [StudentController::class, 'store']);
            $router->get('/students/export', [StudentController::class, 'export']);
            $router->get('/students/slips', [StudentController::class, 'slips']);
            $router->get('/students/import', [StudentController::class, 'importForm']);
            $router->get('/students/import/template', [StudentController::class, 'template']);
            $router->post('/students/import', [StudentController::class, 'analyse']);
            $router->post('/students/import/{id}/process', [StudentController::class, 'process']);
            $router->get('/students/import/{id}', [StudentController::class, 'importResult']);
            $router->get('/students/import/{id}/credentials', [StudentController::class, 'importCredentials']);
            $router->get('/students/{id}', [StudentController::class, 'show']);
            $router->post('/students/{id}', [StudentController::class, 'update']);
            $router->post('/students/{id}/photo', [StudentController::class, 'photo']);
            $router->post('/students/{id}/reset-password', [StudentController::class, 'resetPassword']);

            $router->get('/results', [ResultController::class, 'index']);
            $router->get('/results/export', [ResultController::class, 'export']);
            $router->get('/results/report-cards', [ResultController::class, 'reportCards']);
            $router->post('/results/settings', [ResultController::class, 'settings']);
            $router->post('/results/notify', [ResultController::class, 'notifyReady']);
            $router->get('/results/design', [ResultController::class, 'design']);
            $router->post('/results/design', [ResultController::class, 'saveDesign']);
            $router->post('/results/design/signature', [ResultController::class, 'signature']);
            $router->get('/results/students/{student}', [ResultController::class, 'reportCard']);
            $router->post('/results/students/{student}/remarks', [ResultController::class, 'remarks']);
            $router->post('/results/students/{student}/code', [ResultController::class, 'resultCode']);

            $router->get('/flyer', [\ExamCore\Controllers\FlyerController::class, 'school']);
            $router->get('/settings', [SettingsController::class, 'edit']);
            $router->post('/settings', [SettingsController::class, 'update']);
            $router->post('/settings/logo', [SettingsController::class, 'logo']);
            // Plan & billing (stays reachable while the school is paused for payment; see Authenticate).
            $router->get('/billing', [\ExamCore\Controllers\School\BillingController::class, 'index']);
            $router->post('/billing/pay', [\ExamCore\Controllers\School\BillingController::class, 'pay']);
            $router->get('/billing/payments/{id}', [\ExamCore\Controllers\School\BillingController::class, 'receipt']);
            $router->get('/billing/payments/{id}/proof', [\ExamCore\Controllers\School\BillingController::class, 'proof']);
            $router->get('/settings/rules', [SettingsController::class, 'rules']);
            $router->post('/settings/rules', [SettingsController::class, 'saveRules']);
            $router->get('/activity', [SettingsController::class, 'activity']);
        });
    });

    // ---- Practice Centre (open to everyone; progress follows the student or the device) ------------
    $router->get('/practice', [\ExamCore\Controllers\PracticeController::class, 'home']);
    $router->get('/practice/subject/{slug}', [\ExamCore\Controllers\PracticeController::class, 'subject']);
    $router->get('/practice/mock', [\ExamCore\Controllers\PracticeController::class, 'mock']);
    $router->get('/practice/progress', [\ExamCore\Controllers\PracticeController::class, 'progress']);
    $router->post('/practice/start', [\ExamCore\Controllers\PracticeController::class, 'start']);
    $router->get('/practice/s/{token}', [\ExamCore\Controllers\PracticeController::class, 'run']);
    $router->post('/practice/s/{token}/sync', [\ExamCore\Controllers\PracticeController::class, 'sync']);
    $router->post('/practice/s/{token}/submit', [\ExamCore\Controllers\PracticeController::class, 'submit']);
    $router->get('/practice/s/{token}/result', [\ExamCore\Controllers\PracticeController::class, 'result']);

    // ---- Public: result verification (QR) and parent result checker ---------------------------
    $router->get('/verify/{token}', [VerifyController::class, 'verify']);
    $router->get('/check-result', [VerifyController::class, 'checkForm']);
    $router->post('/check-result', [VerifyController::class, 'check']);

    // ---- Phone notifications (any signed-in role) ----------------------------------------
    $router->post('/push/subscribe', [PushController::class, 'subscribe']);
    $router->post('/push/unsubscribe', [PushController::class, 'unsubscribe']);
    $router->post('/push/test', [PushController::class, 'test']);
    $router->get('/announcements', [PushController::class, 'announcements']);
    $router->get('/push/pending', [PushController::class, 'pending']);

    // ---- Student portal ------------------------------------------------------------------
    $router->get('/s/{slug}', [StudentPortal::class, 'schoolLink']);
    $router->get('/student/login', [StudentPortal::class, 'loginForm'], name: 'student.login');
    $router->post('/student/login', [StudentPortal::class, 'login']);
    $student = new Authenticate($guard, [User::ROLE_STUDENT], '/student/login', schools: $container->get(School::class), area: 'student');
    $router->group(['prefix' => '/student', 'middleware' => [$student]], static function (Router $router): void {
        $router->get('/', [StudentPortal::class, 'dashboard'], name: 'student.dashboard');
        $router->get('/exams/{id}', [ExamRoomController::class, 'lobby']);
        $router->post('/exams/{id}/start', [ExamRoomController::class, 'start']);
        $router->get('/exams/{id}/room', [ExamRoomController::class, 'room']);
        $router->post('/exams/{id}/sync', [ExamRoomController::class, 'sync']);
        $router->post('/exams/{id}/verify', [ExamRoomController::class, 'verify']);
        $router->post('/exams/{id}/approve', [ExamRoomController::class, 'approve']);
        $router->post('/exams/{id}/snapshot', [ExamRoomController::class, 'snapshot']);
        $router->post('/exams/{id}/submit', [ExamRoomController::class, 'submit']);
        $router->get('/exams/{id}/done', [ExamRoomController::class, 'done']);
        $router->get('/announcements', [AnnouncementController::class, 'index']);
        $router->post('/announcements', [AnnouncementController::class, 'store']);
        $router->post('/announcements/{id}/delete', [AnnouncementController::class, 'delete']);
        $router->get('/results', [StudentResults::class, 'index']);
        $router->get('/results/report', [StudentResults::class, 'report']);
        $router->get('/account/password', [AccountController::class, 'passwordForm']);
        $router->post('/account/password', [AccountController::class, 'password']);
    });
};
