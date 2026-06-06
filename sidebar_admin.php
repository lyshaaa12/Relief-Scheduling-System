<?php
$current_page = basename($_SERVER['PHP_SELF']);
$sidebar_name = $_SESSION['name'] ?? 'Administrator';
$sidebar_initial = strtoupper(mb_substr($sidebar_name, 0, 1));
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>tailwind.config={theme:{extend:{fontFamily:{sans:['Inter','sans-serif']}}}}</script>
<script src="https://unpkg.com/lucide@latest"></script>

<button type="button" class="fixed top-3 left-3 z-[60] md:hidden w-10 h-10 rounded-lg bg-slate-900 text-white shadow-lg flex items-center justify-center" onclick="toggleSidebar()" aria-label="Open navigation">
    <i data-lucide="menu" class="w-5 h-5"></i>
</button>
<div id="sidebarBackdrop" class="fixed inset-0 bg-slate-900/50 z-40 hidden md:hidden" onclick="toggleSidebar(false)"></div>

<aside id="appSidebar" class="w-64 bg-slate-900 flex flex-col fixed left-0 top-0 h-screen z-50 -translate-x-full md:translate-x-0 transition-transform duration-200">

    <div class="flex items-center gap-3 px-5 py-5 border-b border-slate-800">
        <div class="w-9 h-9 rounded-xl bg-indigo-600 flex items-center justify-center flex-shrink-0">
            <i data-lucide="book-open" class="w-5 h-5 text-white"></i>
        </div>
        <div class="min-w-0">
            <div class="text-sm font-bold text-white leading-tight truncate">SMK Kota Masai 2</div>
            <div class="text-xs text-slate-400 leading-tight">Admin Panel</div>
        </div>
    </div>

    <nav class="flex-1 px-3 py-4 space-y-0.5 overflow-y-auto">
        <p class="text-[10px] font-semibold text-slate-500 uppercase tracking-widest px-3 mb-2">Navigation</p>

        <a href="admin_dashboard.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= $current_page === 'admin_dashboard.php' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="layout-dashboard" class="w-4 h-4 flex-shrink-0"></i>Dashboard
        </a>

        <a href="admin_relief.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= in_array($current_page, ['admin_relief.php','admin_assign_relief.php','admin_view_relief.php']) ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="arrow-right-left" class="w-4 h-4 flex-shrink-0"></i>Relief Management
        </a>

        <a href="admin_manage_classes.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= $current_page === 'admin_manage_classes.php' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="door-open" class="w-4 h-4 flex-shrink-0"></i>Manage Classes
        </a>

        <a href="admin_manage_teachers.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= $current_page === 'admin_manage_teachers.php' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="users" class="w-4 h-4 flex-shrink-0"></i>Manage Teachers
        </a>

        <a href="admin_manage_timetable.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= in_array($current_page, ['admin_manage_timetable.php','admin_edit_timetable.php']) ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="calendar-days" class="w-4 h-4 flex-shrink-0"></i>Manage Timetables
        </a>

        <a href="admin_reports.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= $current_page === 'admin_reports.php' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="bar-chart-3" class="w-4 h-4 flex-shrink-0"></i>Generate Reports
        </a>

        <a href="profile.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-all duration-150
           <?= $current_page === 'profile.php' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:bg-slate-800 hover:text-white' ?>">
            <i data-lucide="user" class="w-4 h-4 flex-shrink-0"></i>Profile
        </a>
    </nav>

    <div class="px-3 py-3 border-t border-slate-800 space-y-1">
        <div class="flex items-center gap-3 px-3 py-2 rounded-lg">
            <div class="w-7 h-7 rounded-full bg-indigo-600 flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
                <?= $sidebar_initial ?>
            </div>
            <div class="min-w-0">
                <div class="text-xs font-semibold text-white truncate"><?= htmlspecialchars($sidebar_name) ?></div>
                <div class="text-[10px] text-slate-400">Administrator</div>
            </div>
        </div>
        <a href="logout.php" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium text-slate-400 hover:bg-red-500/10 hover:text-red-400 transition-all duration-150">
            <i data-lucide="log-out" class="w-4 h-4 flex-shrink-0"></i>Logout
        </a>
    </div>
</aside>

<script>
function toggleSidebar(forceOpen = null) {
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar || !backdrop) return;

    const shouldOpen = forceOpen === null ? sidebar.classList.contains('-translate-x-full') : forceOpen;
    sidebar.classList.toggle('-translate-x-full', !shouldOpen);
    backdrop.classList.toggle('hidden', !shouldOpen);
}
lucide.createIcons();
</script>
