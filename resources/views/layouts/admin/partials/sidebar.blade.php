<header class="main-nav">
    <div class="sidebar-user text-center">
        {{-- <a class="setting-primary" href="javascript:void(0)"><i data-feather="settings"></i></a> --}}
        <img class="img-50 rounded-circle" src="{{asset('assets/images/dashboard/1.png')}}" alt="" />
        <a href="{{ Route('home') }}"> <h6 class="mt-3 f-14 f-w-600">{{ucfirst(Auth::user()->first_name)}}</h6></a>
        <p class="mb-1 font-roboto">
            @forelse(Auth::user()->member?->member_roles ?? [] as $role)
                <span class="badge bg-info me-1">
                    {{ $role->member_designation->name }}
                </span>
            @empty
                <span class="text-muted">No designation assigned</span>
            @endforelse
        </p>
        
        <p class="mb-0 font-roboto"> <small>{{Auth::user()->Company->name}}</small></p>
        <!-- <p class="mb-0 font-roboto"><small>{{substr(strtoupper(Auth::user()->company->name), 0, 34)}}</small></p> -->
    </div>
    <nav>
        <div class="main-navbar">
            <div class="left-arrow" id="left-arrow"><i data-feather="arrow-left"></i></div>
            <div id="mainnav">
                <ul class="nav-menu custom-scrollbar">
                    <li class="back-btn">
                        <div class="mobile-back text-end"><span>Back</span><i class="fa fa-angle-right ps-2" aria-hidden="true"></i></div>
                    </li>
                    @php
                        // A main menu opens / highlights when the current page belongs to
                        // one of its sub-menus (config/menu_access.php 'routes').
                        $menuAccess = app(\App\Services\MenuAccess::class);
                        $pageKeys = $menuAccess->keysForRoute(\Illuminate\Support\Facades\Route::currentRouteName()) ?? [];
                        $pageMenu = $pageKeys ? $menuAccess->parentOf($pageKeys[0]) : null;
                        if (request()->routeIs('home', 'dashboard')) { $pageMenu = 'summary'; }
                    @endphp
                    @menuVisible('summary')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'summary' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="bar-chart"></i><span>Summary</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'summary' ? 'block' : '' }};">
                            @menuVisible('summary.home')
                            <li><a href="{{route('home')}}" class="{{routeActive('home')}}"> - Summary</a></li>
                            @endmenuVisible
                            @if(auth()->check() && auth()->user()->member && app(\App\Services\CellReports::class)->cellsLedBy(auth()->user())->isNotEmpty())
                            <li><a href="{{route('cell-reports.mine')}}" class="{{routeActive('cell-reports.mine')}}"> - My Cell Report</a></li>
                            @endif
                            @if(auth()->check() && auth()->user()->member && \Illuminate\Support\Facades\DB::table('bible_class_members')->where('member_id', auth()->user()->member->id)->whereIn('role', \App\Models\BibleClass::TEACHER_ROLES)->exists())
                            <li><a href="{{route('bible-classes.mine')}}" class="{{routeActive('bible-classes.mine')}}"> - My Bible Class</a></li>
                            @endif
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('souls')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'souls' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="heart"></i><span>Evangelism</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'souls' ? 'block' : '' }};">
                            @menuVisible('church_setup.souls_dashboard')
                            <li><a href="{{route('invitees.dashboard')}}" class="{{routeActive('invitees.dashboard')}}"> - Dashboard</a></li>
                            @endmenuVisible
                            @menuVisible('summary.my_souls')
                            <li><a href="{{route('my-souls.index')}}" class="{{routeActive('my-souls.index')}}"> - My Souls</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.souls_map')
                            <li><a href="{{route('souls-map.index')}}" class="{{routeActive('souls-map.index')}}"> - Souls Map</a></li>
                            @endmenuVisible
                            @menuVisible('summary.prayer_time')
                            <li><a href="{{route('prayer-time.index')}}" class="{{routeActive('prayer-time.index')}}"> - Prayer Time</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.prayer_room')
                            <li><a href="{{route('prayer-room.index')}}" class="{{routeActive('prayer-room.index')}}"> - Prayer Room</a></li>
                            @endmenuVisible
                            @menuVisible(['church_setup.invitees', 'programs.new_souls'])
                            <li><a href="{{ $menuAccess->can(auth()->user(), 'church_setup.invitees') ? route('invitees.index') : route('new-souls.index') }}" class="{{ request()->routeIs('invitees.index', 'new-souls.index') ? 'active' : '' }}"> - Follow-up</a></li>
                            @endmenuVisible
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('pledges')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'pledges' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="gift"></i><span>Partnership</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'pledges' ? 'block' : '' }};">
                            @menuVisible('pledges.dashboard')
                            <li><a href="{{route('pledges.dashboard')}}" class="{{routeActive('pledges.dashboard')}}"> - Dashboard</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.campaigns')
                            <li><a href="{{route('pledge-campaigns.index')}}" class="{{routeActive('pledge-campaigns.index')}}"> - Campaigns</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.my_pledges')
                            <li><a href="{{route('my-pledges.browse')}}" class="{{routeActive('my-pledges.browse')}}"> - My Pledges</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.manage')
                            <li><a href="{{route('pledge-management.index')}}" class="{{routeActive('pledge-management.index')}}"> - Record / Manage Pledges</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.contributions')
                            <li><a href="{{route('pledge-contributions.index')}}" class="{{routeActive('pledge-contributions.index')}}"> - Contributions / Fulfillment</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.live')
                            <li><a href="{{route('pledge-live.select')}}" class="{{routeActive('pledge-live.select')}}"> - Live Presentation</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.reports')
                            <li><a href="{{route('pledge-reports.index')}}" class="{{routeActive('pledge-reports.index')}}"> - Reports</a></li>
                            @endmenuVisible
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('church_setup')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'church_setup' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="home"></i><span>Administration</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'church_setup' ? 'block' : '' }};">
                            @menuVisible('church_setup.churches')
                            <li><a href="{{route('churches-management')}}" class="{{routeActive('churches-management')}}"> - Churches</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.churches_tree')
                            <li><a href="{{route('churches.tree')}}" class="{{routeActive('churches.tree')}}"> - Churches Tree</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.members')
                            <li><a href="{{route('member.management')}}" class="{{routeActive('member.management')}}"> - Membership</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.member_titles')
                            <li><a href="{{route('member-titles.index')}}" class="{{routeActive('member-titles.index')}}"> - Member Titles</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.duplicates')
                            <li><a href="{{route('duplicates.index')}}" class="{{routeActive('duplicates.index')}}"> - Duplicate Members</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.cells')
                            <li><a href="{{route('cell.management')}}" class="{{routeActive('cell.management')}}"> - Cell System</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.bible_classes')
                            <li><a href="{{route('bible-classes.index')}}" class="{{routeActive('bible-classes.index')}}"> - Bible Classes</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.cell_reports')
                            <li><a href="{{route('cell-reports.index')}}" class="{{routeActive('cell-reports.index')}}"> - Cell Reports</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.departments')
                            <li><a href="{{route('department.management')}}" class="{{routeActive('department.management')}}"> - Departments</a></li>
                            @endmenuVisible
                            @menuVisible('church_setup.ministry_years')
                            <li><a href="{{route('ministry-years.index')}}" class="{{routeActive('ministry-years.index')}}"> - Ministry Years</a></li>
                            @endmenuVisible
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('services')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'services' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="sun"></i><span>Church Attendance</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'services' ? 'block' : '' }};">
                            @menuVisible('services.dashboard')
                            <li><a href="{{route('services.dashboard')}}" class="{{routeActive('services.dashboard')}}"> - Services Dashboard</a></li>
                            @endmenuVisible
                            @menuVisible('services.checkin')
                            <li><a href="{{route('services.checkin')}}" class="{{routeActive('services.checkin')}}"> - Check-in</a></li>
                            @endmenuVisible
                            @menuVisible(['services.services', 'services.times'])
                            <li><a href="{{ $menuAccess->can(auth()->user(), 'services.services') ? route('services.index') : route('services.times') }}" class="{{ request()->routeIs('services.index', 'services.times') ? 'active' : '' }}"> - Services &amp; Times</a></li>
                            @endmenuVisible
                            @menuVisible('services.my_qr')
                            @if(Auth::user()->member)
                            <li><a href="{{route('services.my-qr')}}" class="{{routeActive('services.my-qr')}}"> - My Check-in QR</a></li>
                            @endif
                            @endmenuVisible
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('programs')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'programs' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="calendar"></i><span>Programs</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'programs' ? 'block' : '' }};">
                            @menuVisible('programs.dashboard')
                            <li><a href="{{route('programs.dashboard')}}" class="{{routeActive('programs.dashboard')}}"> - Dashboard</a></li>
                            @endmenuVisible
                            @menuVisible('programs.programs')
                            <li><a href="{{route('programs.index')}}" class="{{routeActive('programs.index')}}"> - Programs</a></li>
                            @endmenuVisible
                            @menuVisible('programs.registrations')
                            <li><a href="{{route('program-reports.registrations')}}" class="{{routeActive('program-reports.registrations')}}"> - Registrations</a></li>
                            @endmenuVisible
                            @menuVisible('programs.my_registrations')
                            <li><a href="{{route('my-programs.browse')}}" class="{{routeActive('my-programs.browse')}}"> - My Registrations</a></li>
                            @endmenuVisible
                            @menuVisible('programs.payments')
                            @php $pendingProgramPayments = \App\Models\ProgramPayment::pending()->count(); @endphp
                            <li><a href="{{route('program-payments.index')}}" class="{{routeActive('program-payments.index')}}"> - Payments @if($pendingProgramPayments)<span class="badge bg-warning text-dark ms-1">{{ $pendingProgramPayments }}</span>@endif</a></li>
                            @endmenuVisible
                            @menuVisible('programs.reports')
                            <li><a href="{{route('program-reports.index')}}" class="{{routeActive('program-reports.index')}}"> - Reports</a></li>
                            @endmenuVisible
                            {{-- Attendance is inside Reports; its own link only for people without Reports. --}}
                            @if($menuAccess->can(auth()->user(), 'programs.attendance') && !$menuAccess->can(auth()->user(), 'programs.reports'))
                            <li><a href="{{route('program-reports.attendance')}}" class="{{routeActive('program-reports.attendance')}}"> - Attendance</a></li>
                            @endif
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('communication')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'communication' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="message-square"></i><span>Communication</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'communication' ? 'block' : '' }};">
                            @menuVisible('programs.sms')
                            <li><a href="{{route('program-sms.index')}}" class="{{routeActive('program-sms.index')}}"> - SMS Templates</a></li>
                            @endmenuVisible
                            @menuVisible('communication.reminders')
                            <li><a href="{{route('sms-reminders.index')}}" class="{{routeActive('sms-reminders.index')}}"> - SMS Reminders</a></li>
                            @endmenuVisible
                            @menuVisible('communication.general_sms')
                            <li><a href="{{route('general-sms.index')}}" class="{{routeActive('general-sms.index')}}"> - General SMS</a></li>
                            @endmenuVisible
                            @menuVisible('communication.birthdays')
                            <li><a href="{{route('birthdays.index')}}" class="{{routeActive('birthdays.index')}}"> - Birthdays</a></li>
                            @endmenuVisible
                        </ul>
                    </li>
                    @endmenuVisible

                    @menuVisible('security')
                    <li class="dropdown">
                        <a class="nav-link menu-title {{ $pageMenu === 'security' ? 'active' : '' }}" href="javascript:void(0)"><i data-feather="settings"></i><span>Security & Settings</span></a>
                        <ul class="nav-submenu menu-content" style="display: {{ $pageMenu === 'security' ? 'block' : '' }};">
                            @menuVisible('security.profile')
                            <li><a href="{{route('security-user-profile')}}" class="{{routeActive('security-user-profile')}}"> - Your Profile</a></li>
                            @endmenuVisible
                            @menuVisible('security.users')
                            <li><a href="{{route('portal-users')}}" class="{{routeActive('portal-users')}}"> - System Users</a></li>
                            @endmenuVisible
                            @menuVisible('security.access_control')
                            <li><a href="{{route('access-control.index')}}" class="{{routeActive('access-control.index')}}"> - Access Control</a></li>
                            @endmenuVisible
                            @menuVisible('pledges.settings')
                            <li><a href="{{route('pledge-settings.index')}}" class="{{routeActive('pledge-settings.index')}}"> - Partnership Settings</a></li>
                            @endmenuVisible
                            @menuVisible('programs.settings')
                            <li><a href="{{route('program-settings.index')}}" class="{{routeActive('program-settings.index')}}"> - Programs Settings</a></li>
                            @endmenuVisible
                        </ul>
                    </li>
                    @endmenuVisible
                </ul>
            </div>
            <div class="right-arrow" id="right-arrow"><i data-feather="arrow-right"></i></div>
        </div>  
    </nav>
</header>
