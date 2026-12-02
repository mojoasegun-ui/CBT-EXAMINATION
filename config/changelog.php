<?php
declare(strict_types=1);

/**
 * Updates log shown in Owner Console → Developer guide → Updates. Newest first.
 * Add one entry for EVERY release to the live site, before uploading: what changed (plain words), the Git commit(s),
 * any database update number, and the main files, so a future developer can follow the history.
 *
 * @return list<array{date:string, title:string, commits:list<string>, migration:?string, changes:list<string>, files:list<string>}>
 */
return [
    [
        'date' => '2026-12-02',
        'title' => 'Public site revamp: one design, working links, phone-first',
        'commits' => ['(this release)'],
        'migration' => null,
        'changes' => [
            'The main address (/) is now the Aremu CBT home page. Free practice moved to /practice (one tap from Home); the old selector stays at /practice/classic. A signed-in person opening / sees the splash then their dashboard; the installed app, signed out, opens student sign-in.',
            'Phones: a bar fixed at the bottom of every public page with "Log in" and "Register your school"; the hero has Log In, Register your school and a free-practice link. Login pages open the sign-in sheet straight away; the sheet has "Register your school free" on every tab.',
            'Links: Home and the logo no longer point at the page you are on; a link to the current page scrolls to the top instead of reloading (public/assets/js/front.js). Menu and footer links verified by a phone-size test robot.',
            'Register a school, forgot/reset password and check-a-result now use a form page layout (layouts/front-form.php): the form is on screen at once on a phone, with a benefits panel on desktop. Previously the form was hidden in a sheet on the register page.',
            '/aremu, /practice (visitors), /privacy and /terms use the same header and footer as the home page. Footer logo name is readable on the dark footer.',
        ],
        'files' => ['app/Controllers/LandingController.php', 'routes/web.php', 'resources/views/layouts/front-form.php', 'resources/views/layouts/signin.php', 'resources/views/layouts/doc.php', 'resources/views/layouts/practice.php', 'resources/views/marketing/aremu.php', 'resources/views/partials/front-nav.php', 'resources/views/partials/front-footer.php', 'public/assets/js/front.js', 'resources/css/portal.css'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Exam: Finish and submit on the last question; student sign-in without school code',
        'commits' => ['78d895e'],
        'migration' => null,
        'changes' => [
            'Exam room: on the last question the Next button becomes "Finish & submit" and opens the submit screen (it used to go grey with no way forward). The Submit button in the top bar can no longer be pushed off a small phone screen: the extra text-size button was removed from the exam header (the exam keeps its own A- and A+).',
            'Student sign-in: the school code is optional. Admission number + password is enough. If two schools use the same admission number and the password fits both, the student is asked to type the school code too. Wrong password or unknown number show the same message, so nobody can discover which numbers exist.',
        ],
        'files' => ['public/assets/js/exam-room.js', 'resources/views/student/exams/room.php', 'app/Services/Auth/AuthService.php', 'app/Models/User.php', 'app/Controllers/Student/PortalController.php', 'resources/views/partials/signin-forms.php', 'tests/Integration/StudentLoginTest.php'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Result emails, report-entry tabs fixed, safer exam default, uploads protection',
        'commits' => ['9927d6a'],
        'migration' => null,
        'changes' => [
            'Releasing an exam results now emails each student who sat it (and their parent or guardian, when an email is on file) the score and a link. Sent in the background by the mail queue, only the first time results are released.',
            'Class report entries: the Attendance / Behaviour / Skills / Comments tabs now open their own tab (they were all stuck on Attendance).',
            'Exams: "Submit automatically after this many warnings" now defaults to 5 for new exams (it was 0 = never). Existing exams keep their saved value; edit an exam to change it.',
            'Security: public/uploads/.htaccess (blocks running any program from the uploads folder) was missing on the live server and is now uploaded.',
        ],
        'files' => ['app/Services/EmailService.php', 'app/Jobs/SendExamResultEmail.php', 'app/Controllers/School/ExamController.php', 'app/Core/Application.php', 'app/Models/SchoolExam.php', 'resources/views/school/report-entries/index.php', 'public/uploads/.htaccess'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'New Aremu CBT logo everywhere; white hero with picture card; /aremu page refreshed',
        'commits' => ['0cf3cd4'],
        'migration' => null,
        'changes' => [
            'Logo: the graduation cap on a computer screen with an orange tick (vector, public/assets/images/aremu/logo/aremu-cbt-mark.svg) in the front page header and sign-in card, sidebar, sign-in pages, practice pages, splash, browser tab and phone app icons.',
            'Sign-in front page (tablet and desktop): white hero; one large picture card on the left with the headline, points and buttons over it (slow zoom, text slide-in, floating badge); sign-in card on the right; white top menu. Phones keep the banner slider.',
            '/aremu page: renamed to Aremu Technology with the new logo, real platform numbers instead of fixed figures, and sections/images that are always visible (scroll animation only slides them up).',
        ],
        'files' => ['public/assets/images/aremu/logo/aremu-cbt-mark.svg', 'public/assets/icons/*.png', 'resources/views/partials/brand-mark.php', 'resources/views/partials/front-vars.php', 'resources/views/layouts/signin.php', 'resources/views/marketing/aremu.php', 'resources/css/portal.css', 'resources/css/input.css'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Front page: big centre picture, real app screenshots; results chart labels',
        'commits' => ['e315061'],
        'migration' => null,
        'changes' => [
            'Desktop centre picture: large, sharp corners, fills the centre from the top of the hero to the bottom of the sign-in card. It no longer starts invisible (it was blank on some laptop screens when the fade-in stalled).',
            'Feature cards show real screenshots of the app (exam builder, live monitor, results, broadsheet, exam rules, question bank) in a browser frame, with hover zoom and a slide-up as they scroll in.',
            'Results chart: columns are labelled with the grade (A1 … F9) instead of "1".',
            'Phone top bar: dark mode moved into the Aa menu so the bar fits small screens.',
        ],
        'files' => ['resources/views/layouts/signin.php', 'public/assets/js/signin.js', 'resources/css/portal.css', 'public/assets/images/aremu/screens/', 'resources/views/partials/portal/bar-chart.php', 'resources/views/partials/text-size.php'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Sidebar with quick actions and folders; text size for easy reading',
        'commits' => ['c976ae5'],
        'migration' => null,
        'changes' => [
            'Sidebar: orange "Quick actions" menu with the jobs each role does most (set an exam, add a student, add many questions, confirm payments…), "Find a page" search, and groups that open and close like folders (remembered on the device; the group of the open page is always open).',
            'Text size button (Aa) in the top bar and in the exam room: Normal, Large, Larger, Largest. The page content and menu grow; saved on the device, so nobody needs glasses to read.',
        ],
        'files' => ['resources/views/layouts/portal.php', 'resources/views/partials/text-size.php', 'resources/views/partials/portal/head.php', 'resources/views/student/exams/room.php', 'public/assets/js/portal.js', 'resources/css/portal.css'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Developer guide and updates log in the Owner Console',
        'commits' => ['7917938'],
        'migration' => null,
        'changes' => [
            'Owner Console → Developer guide: how a page is made, where files live, migrations, the safe release routine, finding errors, editing safely.',
            'Updates log: every release with what changed, commits, database update and main files (from config/changelog.php).',
        ],
        'files' => ['app/Controllers/Console/GuideController.php', 'resources/views/console/guide/index.php', 'config/changelog.php', 'routes/portal.php', 'resources/views/layouts/portal.php'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Cheating alert, splash screen, steady exam clock',
        'commits' => ['9d8ba78', '298bf05'],
        'migration' => null,
        'changes' => [
            'At a student\'s 2nd warning (left the app, left full screen, copied, camera off, no face, another face, face mismatch) every school admin and the teacher who set the exam get one push alert, linking to the student\'s exam report with the timeline and camera photos. Once per sitting.',
            'People still signed in who open the app see a short animated splash, then their own dashboard. Expired sessions see the normal front page.',
            'Exam countdown (school exams, mock and free practice) is checked 4 times a second and corrected for network delay, so it no longer stutters backwards on a slow host.',
        ],
        'files' => ['app/Services/CheatAlertService.php', 'app/Controllers/Student/ExamRoomController.php', 'app/Controllers/SimulatorController.php', 'resources/views/public/splash.php', 'public/assets/js/exam-room.js', 'public/assets/js/practice.js', 'public/assets/js/simulator.js', 'resources/views/school/exams/report.php'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Print shop on WhatsApp, offline question drafts',
        'commits' => ['f810169'],
        'migration' => null,
        'changes' => [
            'Paper exam page: "Send it to the print shop" makes signed links (7 days) to the question paper and the named answer sheets, never the marking scheme. WhatsApp button, copies count and copy message.',
            'Add many questions keeps unsaved questions on the phone (no data needed) until they are saved.',
        ],
        'files' => ['app/Services/PrintLink.php', 'app/Controllers/PrintLinkController.php', 'app/Services/PaperService.php', 'resources/views/school/paper/hub.php', 'public/assets/js/bank-quick.js', 'routes/web.php'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Billing by verified bank transfer',
        'commits' => ['6585be7'],
        'migration' => '035 (payments table, schools.suspend_reason)',
        'changes' => [
            'Schools choose a plan, pay by bank transfer with a reference, upload the receipt picture; the owner confirms or rejects in Owner Console → Payments.',
            'Reminders 7, 3 and 1 days before the end, 7 days grace, then the school is paused (never during a running exam); the admin can still reach Plan & billing to pay.',
            'Bank details are entered by the owner in Payments → Bank details (never written in code).',
        ],
        'files' => ['app/Services/BillingService.php', 'app/Services/ReceiptStore.php', 'app/Controllers/School/BillingController.php', 'app/Controllers/Console/PaymentController.php', 'app/Middleware/Authenticate.php', 'database/migrations/2026_12_01_000035_billing_payments.php'],
    ],
    [
        'date' => '2026-12-01',
        'title' => 'Pricing page, departments, Add many questions, mobile front door',
        'commits' => ['49ad640', 'e517bfa', '2e2a6b7'],
        'migration' => null,
        'changes' => [
            'Public pricing page with real plans, term/year switch, cost calculator and parent-pay split.',
            'Exams can be for selected departments only (e.g. SS 3 Science); enforced everywhere the exam appears.',
            'Add up to 20 questions at once; exam builder subject counts fixed; app-style phone front door with slider and slide-up sign-in.',
        ],
        'files' => ['app/Controllers/MarketingController.php', 'app/Models/SchoolExam.php', 'app/Controllers/BankController.php', 'resources/views/layouts/signin.php'],
    ],
    [
        'date' => '2026-11-30',
        'title' => 'Aremu CBT sign-in and front door',
        'commits' => ['09cce62', '6fe8f9c', 'b3f2c34', 'b75b63f', '2d01f4c'],
        'migration' => null,
        'changes' => ['New branded sign-in with Student / Teacher / Admin tabs, live statistics and product sections.'],
        'files' => ['resources/views/layouts/signin.php', 'public/assets/js/signin.js', 'resources/css/portal.css'],
    ],
    [
        'date' => '2026-11-29',
        'title' => 'School workflow: score sheet, report cards, reminders, sign-in sessions',
        'commits' => ['20e3788', '3770820'],
        'migration' => '030–034',
        'changes' => ['Answer-key paper tests, exam rules, assessment scheme, score sheet, report card settings, exam reminders, owner-set sign-in session lengths.'],
        'files' => ['app/Services/ScoreSheetService.php', 'app/Services/ReportDetailsService.php', 'app/Services/ExamReminderService.php', 'app/Services/Auth/SessionPolicy.php'],
    ],
];
