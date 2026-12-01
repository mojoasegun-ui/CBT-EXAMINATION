<?php
declare(strict_types=1);

/**
 * Every module a school can have, in the order the school admin sees them in the sidebar. This is the single list the sidebar
 * and the "coming soon" pages read, so adding a module later means changing one place.
 *
 * path:     where the module lives today, or null while it is still being built ("Soon").
 * features: what the module will do, shown on its page.
 * parity:   the matching screen in the Liberation school software, kept so no feature there is forgotten.
 */
return [
    'Overview' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'path' => '/school'],
        ['key' => 'announcements', 'label' => 'Announcements', 'icon' => 'bell', 'path' => '/school/announcements'],
    ],
    'People' => [
        ['key' => 'students', 'label' => 'Students', 'icon' => 'graduation', 'path' => '/school/students'],
        ['key' => 'admissions', 'label' => 'Admissions & applicants', 'icon' => 'file-text', 'path' => null, 'parity' => 'admin_applicants, apply, admissions',
            'blurb' => 'Let families apply to your school online and turn accepted applicants into students in one tap.',
            'features' => ['A public online application form on your school page', 'Review, accept, decline or waitlist each applicant', 'Admission numbers and printable admission letters', 'Accepted applicants become students with their class assigned', 'Optional entrance exam on the school CBT']],
        ['key' => 'teachers', 'label' => 'Teachers & staff', 'icon' => 'users', 'path' => '/school/teachers'],
        ['key' => 'parents', 'label' => 'Parents & guardians', 'icon' => 'user', 'path' => null, 'parity' => 'parents table, parent portal',
            'blurb' => 'Give every parent their own sign-in and dashboard for their children.',
            'features' => ['Parents link to their children with the admission number and a code', 'One parent account for several children, with a child switcher', 'Results, report cards, attendance, fees and notices in one place', 'Alerts for new results, absences and fee reminders']],
        ['key' => 'records', 'label' => 'Records & history', 'icon' => 'list-checks', 'path' => '/school/records'],
    ],
    'Academics' => [
        ['key' => 'classes', 'label' => 'Classes', 'icon' => 'school', 'path' => '/school/classes'],
        ['key' => 'promotion', 'label' => 'Promotion', 'icon' => 'graduation', 'path' => '/school/promotion'],
        ['key' => 'subjects', 'label' => 'Subjects', 'icon' => 'book', 'path' => '/school/subjects'],
        ['key' => 'departments', 'label' => 'Departments', 'icon' => 'layers', 'path' => '/school/departments'],
        ['key' => 'academic', 'label' => 'Academic year', 'icon' => 'calendar', 'path' => '/school/academic'],
        ['key' => 'grading', 'label' => 'Grading scale', 'icon' => 'sliders', 'path' => '/school/grading'],
        ['key' => 'timetable', 'label' => 'Timetable', 'icon' => 'clock', 'path' => null, 'parity' => 'admin_timetable, teacher_schedule, student_timetable',
            'blurb' => 'Build the class timetable once and everyone sees their own view.',
            'features' => ['A weekly timetable builder for every class', 'Clash checks for teachers and rooms', 'Each teacher sees their own schedule, each student their class', 'Exam timetable and holidays on the same calendar']],
        ['key' => 'attendance', 'label' => 'Attendance', 'icon' => 'check-circle', 'path' => null, 'parity' => 'admin_attendance, teacher_attendance, student_attendance',
            'blurb' => 'Take attendance in seconds and let parents know about absences.',
            'features' => ['Morning and afternoon registers by class', 'Mark present, absent, late or excused, with remarks', 'Reports by student, class and term', 'Automatic alerts to parents for absences', 'QR or ID-card check-in']],
        ['key' => 'assignments', 'label' => 'Assignments & homework', 'icon' => 'file-text', 'path' => null, 'parity' => 'admin_post_assignment, teacher_assignments, student_assignments',
            'blurb' => 'Teachers post work, students submit it, and scores flow into the term record.',
            'features' => ['Teachers post assignments with due dates and files', 'Students submit from their phone', 'Grading and feedback per student', 'Reminders before the deadline']],
        ['key' => 'lessons', 'label' => 'Lesson plans & notes', 'icon' => 'book', 'path' => null, 'parity' => 'lesson_plans',
            'blurb' => 'Keep schemes of work, lesson plans and class notes in one place.',
            'features' => ['Termly scheme of work per subject', 'Lesson plans reviewed by the head of department', 'Notes and links shared with students']],
        ['key' => 'library', 'label' => 'Digital library', 'icon' => 'library', 'path' => null, 'parity' => 'student_library, school_library',
            'blurb' => 'A shelf of books, past materials and videos students can open on their phones.',
            'features' => ['Browse by class, subject and category', 'Upload PDFs and links for students', 'Search across the whole library', 'See what is most read']],
    ],
    'Assessment' => [
        ['key' => 'bank', 'label' => 'Question bank', 'icon' => 'library', 'path' => '/school/bank'],
        ['key' => 'exams', 'label' => 'Exams & schedule', 'icon' => 'calendar', 'path' => '/school/exams'],
        ['key' => 'scores', 'label' => 'Score sheet', 'icon' => 'list-checks', 'path' => '/school/scores'],
        ['key' => 'class-report', 'label' => 'Class report entries', 'icon' => 'file-text', 'path' => '/school/class-report'],
        ['key' => 'results', 'label' => 'Results & report cards', 'icon' => 'chart', 'path' => '/school/results'],
        ['key' => 'pins', 'label' => 'Result PINs & scratch cards', 'icon' => 'key', 'path' => null, 'parity' => 'generate_pins, pin_pay_init, result_pins, check_result',
            'blurb' => 'Sell or hand out result-checking PINs so parents can view results themselves.',
            'features' => ['Generate PINs by class and term', 'Parents buy a PIN online, or you give it out', 'Usage limits and expiry per PIN', 'Sales and usage report']],
    ],
    'Money & store' => [
        ['key' => 'fees', 'label' => 'Fees & payments', 'icon' => 'database', 'path' => null, 'parity' => 'fees, fee_payments, school_fees',
            'blurb' => 'Set fees, collect payments online and always know who owes what.',
            'features' => ['Fee structure by class and term, with discounts and instalments', 'Online payment and bank-transfer proof approval', 'Automatic receipts with receipt numbers', 'Debtors list and fee reminders to parents', 'Income reports by term']],
        ['key' => 'shop', 'label' => 'School shop', 'icon' => 'globe', 'path' => null, 'parity' => 'admin_marketplace, student_marketplace, checkout, orders',
            'blurb' => 'Sell uniforms, textbooks and stationery to your families, with orders you can track.',
            'features' => ['Products with photos, prices and categories', 'Cart, checkout and delivery address', 'Online payment or uploaded payment proof, approved by admin', 'Order status from received to delivered', 'Stock and sales reports']],
        ['key' => 'wallet', 'label' => 'Student wallet', 'icon' => 'database', 'path' => null, 'parity' => 'student_wallet',
            'blurb' => 'A safe wallet for pocket money and school purchases.',
            'features' => ['Top up by parents', 'Spend at the school shop', 'Statement of every transaction']],
    ],
    'Communication' => [
        ['key' => 'messages', 'label' => 'Messages', 'icon' => 'mail', 'path' => null, 'parity' => 'school_chats, chat_messages, student_message',
            'blurb' => 'Private messages between teachers, parents and students, kept inside the school.',
            'features' => ['One-to-one and class messages', 'Teacher and parent conversations', 'Unread counts on the notification bell', 'Phone alerts for new messages']],
        ['key' => 'events', 'label' => 'Events & calendar', 'icon' => 'calendar', 'path' => null, 'parity' => 'school_events, school_polls',
            'blurb' => 'Share the school calendar and run quick polls.',
            'features' => ['Events with dates, places and reminders', 'Holidays and term dates on one calendar', 'Polls for parents and students']],
    ],
    'Community' => [
        ['key' => 'houses', 'label' => 'Houses, clubs & awards', 'icon' => 'sparkles', 'path' => null, 'parity' => 'house_points, school_clubs, student_badges, student_achievements',
            'blurb' => 'Houses, clubs, badges and achievements that keep students engaged.',
            'features' => ['House points and leaderboards', 'Clubs and societies with members', 'Badges and achievements', 'Study streaks']],
        ['key' => 'feed', 'label' => 'School feed & reels', 'icon' => 'wifi-off', 'path' => null, 'parity' => 'student_feed, student_reels, school_stories',
            'blurb' => 'A moderated school feed for news, photos and short videos.',
            'features' => ['Posts, photos and short videos', 'Likes and comments', 'Teacher and admin moderation', 'Class and school-wide channels']],
    ],
    'School website' => [
        ['key' => 'homepage', 'label' => 'Website & home page', 'icon' => 'globe', 'path' => null, 'parity' => 'admin_homepage, admin_settings (theme), index.php',
            'blurb' => 'Edit your school website and sign-in page yourself, so the platform feels like your own.',
            'features' => ['Hero slider, gallery and about us', 'Principal photo and message', 'News, events and contact details', 'Sign-in page slider with your own student photos', 'Your school colour across the portal']],
    ],
    'Insights' => [
        ['key' => 'analytics', 'label' => 'Analytics', 'icon' => 'chart', 'path' => null,
            'blurb' => 'See how your school is doing at a glance.',
            'features' => ['Enrolment, attendance and results trends', 'Pass rates by class and subject', 'Fee collection against target', 'Students who need attention']],
    ],
    'School' => [
        ['key' => 'settings', 'label' => 'Profile & branding', 'icon' => 'palette', 'path' => '/school/settings'],
        ['key' => 'flyer', 'label' => 'Flyer & QR', 'icon' => 'sparkles', 'path' => '/school/flyer'],
        ['key' => 'roles', 'label' => 'Roles & permissions', 'icon' => 'shield', 'path' => null,
            'blurb' => 'Decide exactly what each member of staff can see and do.',
            'features' => ['Roles such as bursar, form teacher, head of department and librarian', 'Per-module permissions', 'Changes recorded in the activity log']],
        ['key' => 'billing', 'label' => 'Plan & billing', 'icon' => 'database', 'path' => '/school/billing',
            'blurb' => 'See your plan, trial days left and unlock more modules.',
            'features' => ['Your plan and trial countdown', 'Upgrade and pay online', 'Invoices and payment history']],
        ['key' => 'activity', 'label' => 'Activity log', 'icon' => 'list-checks', 'path' => '/school/activity'],
    ],
    'Account' => [
        ['key' => 'password', 'label' => 'Password', 'icon' => 'key', 'path' => '/school/account/password'],
        ['key' => 'two-factor', 'label' => 'Two-step verification', 'icon' => 'shield', 'path' => '/school/account/two-factor'],
    ],
];
