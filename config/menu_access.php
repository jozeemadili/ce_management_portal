<?php

/*
|--------------------------------------------------------------------------
| Menu access (Security & Settings > Access Control)
|--------------------------------------------------------------------------
|
| Each user sees only the menus given to them (ADMIN users see everything).
| Giving a main menu gives all its sub-menus, including ones added later;
| giving one sub-menu also shows its main menu header.
|
| 'routes' maps route names (wildcards allowed) to the menu key(s) that open
| them - a page is blocked unless the user has ANY of the listed keys, so a
| hidden link can't be opened by typing its URL. Routes not listed here
| (logout, shared look-ups, own-profile actions) need only a login.
|
| Adding a page: add its sub-menu under 'menus', its route(s) under 'routes',
| and wrap the sidebar link in @menuVisible('<key>').
*/

return [

    // Everyone with a login gets these (their data is only their own, or
    // read-only like the list of services).
    'always' => [
        'summary.home',
        'summary.my_souls',
        'summary.my_cell_report',
        'summary.my_bible_class',
        'summary.prayer_time',
        'security.profile',
        'pledges.my_pledges',
        'services.my_qr',
        'services.services',
        'programs.my_registrations',
    ],

    // The current pastor / head of a church gets these automatically, for
    // that church and every church under it (App\Services\ChurchScope).
    // A main menu key brings all its sub-menus.
    // Not given to pastors automatically (church-wide settings); grant them
    // explicitly under Access Control.
    'heads_except' => [
        'church_setup.ministry_years',
    ],

    'heads' => [
        'church_setup',
        'church_setup.invitees',
        'church_setup.souls_dashboard',
        'church_setup.souls_map',
        'church_setup.cell_reports',
        'church_setup.prayer_room',
        'church_setup.bible_classes',
        'pledges.dashboard',
        'pledges.campaigns',
        'pledges.contributions',
    ],

    // Sub-menus that moved to another main menu: a grant of the old main
    // menu still includes them.
    'moved' => [
        'church_setup' => ['church_setup.invitees', 'church_setup.souls_dashboard', 'church_setup.souls_map'],
        'programs' => ['programs.new_souls', 'programs.sms', 'programs.settings'],
        'pledges' => ['pledges.settings'],
    ],

    'menus' => [
        'summary' => [
            'label' => 'Summary',
            'children' => [
                'summary.home' => 'Summary',
                'summary.my_cell_report' => 'My Cell Report (cell leaders: always on)',
                'summary.cell_report_submit' => 'Submit & view the report of my cell (for members who are not the leader, e.g. cell secretary)',
                'summary.my_bible_class' => 'My Bible Class (teachers)',
            ],
        ],
        // Main menu keys and sub-menu keys keep their old names (only labels
        // and places changed) so Access Control grants and the app still work.
        'souls' => [
            'label' => 'Evangelism',
            'children' => [
                'church_setup.souls_dashboard' => 'Dashboard',
                'summary.my_souls' => 'My Souls & Record Souls Won',
                'church_setup.souls_map' => 'Souls Map',
                'church_setup.invitees' => 'Follow-up of souls',
                'programs.new_souls' => 'Follow-up by service / program',
                'summary.prayer_time' => 'Prayer Time (everyone: pray with a timer)',
                'church_setup.prayer_room' => 'Prayer Room (intercession)',
            ],
        ],
        'pledges' => [
            'label' => 'Partnership',
            'children' => [
                'pledges.dashboard' => 'Dashboard',
                'pledges.campaigns' => 'Campaigns',
                'pledges.my_pledges' => 'My Pledges',
                'pledges.manage' => 'Record / Manage Pledges',
                'pledges.contributions' => 'Contributions / Fulfillment',
                'pledges.live' => 'Live Presentation',
                'pledges.reports' => 'Reports',
            ],
        ],
        'church_setup' => [
            'label' => 'Administration',
            'children' => [
                'church_setup.churches' => 'Churches',
                'church_setup.churches_tree' => 'Churches tree',
                'church_setup.members' => 'Membership',
                'church_setup.member_titles' => 'Member Titles',
                'church_setup.duplicates' => 'Duplicate Members',
                'church_setup.cells' => 'Cell System',
                'church_setup.cell_reports' => 'Cell Reports (who reported)',
                'church_setup.bible_classes' => 'Bible Classes (foundation school)',
                'church_setup.departments' => 'Departments',
                'church_setup.ministry_years' => 'Ministry Years',
            ],
        ],
        'services' => [
            'label' => 'Church Attendance',
            'children' => [
                'services.dashboard' => 'Services Dashboard',
                'services.checkin' => 'Check-in',
                'services.services' => 'Services (list)',
                'services.times' => 'Service Times',
                'services.my_qr' => 'My Check-in QR',
                'services.manage' => 'Manage services (quick setup, training, activate)',
            ],
        ],
        'programs' => [
            'label' => 'Programs',
            'children' => [
                'programs.dashboard' => 'Dashboard',
                'programs.programs' => 'Programs',
                'programs.delete' => 'Delete programs',
                'programs.registrations' => 'Registrations (all programs)',
                'programs.my_registrations' => 'My Registrations',
                'programs.payments' => 'Payments',
                'programs.reports' => 'Reports',
                'programs.attendance' => 'Attendance report',
            ],
        ],
        'communication' => [
            'label' => 'Communication',
            'children' => [
                'programs.sms' => 'SMS Templates',
                'communication.reminders' => 'SMS Reminders',
                'communication.general_sms' => 'General SMS',
                'communication.birthdays' => 'Birthdays & birthday SMS',
            ],
        ],
        'security' => [
            'label' => 'Security & Settings',
            'children' => [
                'security.profile' => 'Your Profile',
                'security.users' => 'System Users',
                'security.access_control' => 'Access Control',
                'pledges.settings' => 'Partnership Settings',
                'programs.settings' => 'Programs Settings',
            ],
        ],
    ],

    'routes' => [
        // Summary
        'home' => 'summary.home',
        'general' => 'summary.home',
        'my-souls.*' => 'summary.my_souls',

        // Church Setup
        'churches-*' => 'church_setup.churches',
        'churches.transfer.history' => 'church_setup.churches',
        'churches.tree' => 'church_setup.churches_tree',
        'churches.by.designation' => ['church_setup.churches', 'church_setup.members'],
        'member.management' => 'church_setup.members',
        'members-export' => 'church_setup.members',
        'members.import*' => 'church_setup.members',
        'members.update' => 'church_setup.members',
        'member-titles.*' => 'church_setup.member_titles',
        'duplicates.*' => 'church_setup.duplicates',
        'invitees.index' => 'church_setup.invitees',
        'invitees.update' => 'church_setup.invitees',
        'invitees.assign' => ['church_setup.invitees', 'church_setup.souls_dashboard', 'services.dashboard'],
        'invitees.make-member' => 'church_setup.invitees',
        'invitees.removed' => 'church_setup.invitees',
        'invitees.remove' => 'church_setup.invitees',
        'invitees.restore' => 'church_setup.invitees',
        'prayer-time.*' => 'summary.prayer_time',
        'prayer-room.store' => ['church_setup.invitees', 'church_setup.prayer_room'],
        'prayer-room.*' => 'church_setup.prayer_room',
        'ministry-years.*' => 'church_setup.ministry_years',
        'bible-classes.mine' => ['summary.my_bible_class', 'church_setup.bible_classes'],
        'bible-classes.progress' => ['summary.my_bible_class', 'church_setup.bible_classes'],
        'bible-classes.*' => 'church_setup.bible_classes',
        'cell-reports.index' => 'church_setup.cell_reports',
        'cell-reports.remind' => 'church_setup.cell_reports',
        'cell-reports.*' => ['summary.my_cell_report', 'church_setup.cell_reports'],
        'invitees.dashboard' => 'church_setup.souls_dashboard',
        'souls-map.*' => ['church_setup.souls_map', 'church_setup.souls_dashboard'],
        'cell.management' => 'church_setup.cells',
        'cells-export' => 'church_setup.cells',
        'cells.*' => 'church_setup.cells',
        'department.management' => 'church_setup.departments',
        'departments-export' => 'church_setup.departments',
        'departments.*' => 'church_setup.departments',

        // Pledges
        'pledges.dashboard' => 'pledges.dashboard',
        'pledge-campaigns.*' => 'pledges.campaigns',
        'my-pledges.*' => 'pledges.my_pledges',
        'pledge-scan.show' => ['pledges.contributions', 'pledges.manage'],
        'pledge-management.*' => 'pledges.manage',
        'pledge-contributions.*' => 'pledges.contributions',
        'pledge-live.*' => 'pledges.live',
        'pledge-reports.*' => 'pledges.reports',
        'pledge-settings.*' => 'pledges.settings',

        // Church Services
        'services.index' => 'services.services',
        'services.setup' => 'services.manage',
        'services.training.*' => 'services.manage',
        'services.times' => 'services.times',
        'services.times.save' => 'services.times',
        'services.checkin' => 'services.checkin',
        'services.checkin.*' => 'services.checkin',
        'services.members' => 'services.checkin',
        'services.new-souls' => 'services.checkin',
        'services.scan' => 'services.checkin',
        'services.dashboard' => 'services.dashboard',
        'services.followup' => 'services.dashboard',
        'services.report' => ['services.dashboard', 'services.checkin'],
        'services.report.*' => 'services.dashboard',
        'services.my-qr' => 'services.my_qr',

        // Programs & Attendance
        'programs.delete-info' => 'programs.delete',
        'programs.destroy' => 'programs.delete',
        'programs.dashboard' => 'programs.dashboard',
        'programs.index' => 'programs.programs',
        'programs.export' => 'programs.programs',
        'programs.store' => 'programs.programs',
        'programs.update' => 'programs.programs',
        'programs.status' => ['programs.programs', 'services.manage'],
        'programs.show' => ['programs.programs', 'services.services'],
        'programs.checkin-poster' => ['programs.programs', 'services.services'],
        'program-attendance.*' => ['programs.programs', 'programs.attendance'],
        'program-scan.*' => ['programs.attendance', 'programs.programs'],
        'my-programs.*' => 'programs.my_registrations',
        'program-payments.submit' => 'programs.my_registrations',
        'program-payments.proof' => ['programs.payments', 'programs.my_registrations'],
        'program-payments.*' => 'programs.payments',
        'new-souls.*' => 'programs.new_souls',
        'program-reports.attendance*' => 'programs.attendance',
        'program-reports.pdf-attendance' => 'programs.attendance',
        'program-reports.registrations*' => ['programs.registrations', 'programs.reports'],
        'program-reports.*' => 'programs.reports',
        'program-sms.remind' => ['programs.sms', 'communication.reminders', 'programs.programs'],
        'program-sms.*' => 'programs.sms',
        'sms-reminders.*' => 'communication.reminders',
        'general-sms.show' => ['communication.general_sms', 'communication.birthdays'],
        'general-sms.check' => ['communication.general_sms', 'communication.birthdays'],
        'general-sms.*' => 'communication.general_sms',
        'birthdays.*' => 'communication.birthdays',
        'program-settings.*' => 'programs.settings',

        // Security & Settings
        'security-user-profile' => 'security.profile',
        'security-user-change_password' => 'security.profile',
        'my-birthday.save' => 'security.profile',
        'portal-users*' => 'security.users',
        'manage-user-profile' => 'security.users',
        'product-status-update' => 'security.users',
        'security-system-*' => 'security.users',
        'access-control.*' => 'security.access_control',
        'properties-reports' => 'security.users', // old template page

        // Mobile app API (routes/api.php, named api.*) - the same menus, so
        // one assignment covers the portal and the app. Not listed (login
        // only): api.dashboard, api.me.phones.* (own numbers).
        'api.me.checkin-qr' => 'services.my_qr',
        'api.services.*' => 'services.checkin',
        'api.invitees.*' => 'church_setup.invitees',
        'api.prayer-time.*' => 'summary.prayer_time',
        'api.prayer-room.store' => ['church_setup.invitees', 'church_setup.prayer_room'],
        'api.prayer-room.*' => 'church_setup.prayer_room',
        'api.bible-classes.*' => ['summary.my_bible_class', 'church_setup.bible_classes'],
        'api.cell-reports.overview' => 'church_setup.cell_reports',
        'api.cell-reports.*' => ['summary.my_cell_report', 'church_setup.cell_reports'],
        'api.souls.mine' => 'summary.my_souls',
        'api.souls.record' => 'summary.my_souls',
        'api.souls.dashboard' => ['church_setup.souls_dashboard', 'programs.new_souls'],
        'api.pledges.members.search' => 'pledges.manage',
        'api.pledges.*' => ['pledges.my_pledges', 'pledges.manage'],
        'api.programs.scan.*' => ['programs.attendance', 'programs.programs'],
        'api.programs.*' => 'programs.my_registrations',
    ],

    // Menus that also control screens of the mobile app (shown on the
    // Access Control page so the admin knows one tick covers both).
    'app' => [
        'church_setup.invitees' => 'Follow-up',
        'church_setup.souls_dashboard' => 'Souls Dashboard',
        'summary.my_souls' => 'My Souls',
        'pledges.my_pledges' => 'Campaigns, My Pledges, Make a Pledge',
        'pledges.manage' => 'Pledge on behalf of someone',
        'services.checkin' => 'Service Check-in',
        'services.my_qr' => 'My Check-in QR',
        'programs.my_registrations' => 'Events, My Registrations',
        'programs.attendance' => 'Scan Event Registration QR',
        'programs.programs' => 'Scan Event Registration QR',
    ],
];
