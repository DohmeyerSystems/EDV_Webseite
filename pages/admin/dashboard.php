<?php
requireAuth();
requireRole('admin');

$db = getDB();

// Get statistics
$stats = [
    'totalOrders' => $db->fetch("SELECT COUNT(*) as count FROM orders")['count'],
    'paidOrders' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status = 'paid'")['count'],
    'pendingOrders' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status IN ('pending', 'pending_payment')")['count'],
    'totalRevenue' => $db->fetch("SELECT SUM(total_amount) as total FROM orders WHERE status = 'paid'")['total'] ?? 0,
    'totalUsers' => $db->fetch("SELECT COUNT(*) as count FROM users")['count'],
    'totalServices' => $db->fetch("SELECT COUNT(*) as count FROM services")['count']
];

// Recent orders
$recentOrders = $db->fetchAll(
    "SELECT o.*, s.name as service_name, s.category as service_category,
            CONCAT(ci.first_name, ' ', ci.last_name) as customer_name
     FROM orders o 
     LEFT JOIN services s ON o.service_id = s.id
     LEFT JOIN customer_info ci ON o.id = ci.order_id
     ORDER BY o.created_at DESC LIMIT 10"
);

// Monthly revenue chart data
$monthlyRevenue = $db->fetchAll(
    "SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        SUM(total_amount) as revenue,
        COUNT(*) as order_count
     FROM orders 
     WHERE status = 'paid' 
     AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
     GROUP BY DATE_FORMAT(created_at, '%Y-%m')
     ORDER BY month"
);

$pageTitle = 'Admin Dashboard - Dohmeyer Systems';
$pageDescription = 'Administrative Übersicht über Bestellungen, Umsätze und Systemstatistiken.';

ob_start();
?>

<!-- Header -->
<div class="mb-8">
    <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-2">
        Admin <span class="bg-gradient-to-r from-admin-600 to-admin-700 bg-clip-text text-transparent">Dashboard</span>
    </h1>
    <p class="text-gray-600 flex items-center">
        <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
        </svg>
        Systemübersicht und Verwaltung
    </p>
</div>
    
<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-6 mb-8">
    <!-- Total Orders -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-blue-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Bestellungen</p>
                <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-blue-700 rounded-lg flex items-center justify-center shadow-md transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo $stats['totalOrders']; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-blue-700"></div>
    </div>

    <!-- Paid Orders -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-green-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Bezahlt</p>
                <div class="w-10 h-10 bg-gradient-to-br from-green-500 to-green-700 rounded-lg flex items-center justify-center shadow-md transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo $stats['paidOrders']; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-green-500 to-green-700"></div>
    </div>

    <!-- Pending Orders -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-yellow-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Ausstehend</p>
                <div class="w-10 h-10 bg-gradient-to-br from-yellow-500 to-yellow-700 rounded-lg flex items-center justify-center shadow-md transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo $stats['pendingOrders']; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-yellow-500 to-yellow-700"></div>
    </div>

    <!-- Total Revenue -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-purple-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Umsatz</p>
                <div class="w-10 h-10 bg-gradient-to-br from-purple-500 to-purple-700 rounded-lg flex items-center justify-center shadow-md transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo formatPrice($stats['totalRevenue']); ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-500 to-purple-700"></div>
    </div>

    <!-- Total Users -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-indigo-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Benutzer</p>
                <div class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-indigo-700 rounded-lg flex items-center justify-center shadow-md transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo $stats['totalUsers']; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-indigo-500 to-indigo-700"></div>
    </div>

    <!-- Total Services -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-teal-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Services</p>
                <div class="w-10 h-10 bg-gradient-to-br from-teal-500 to-teal-700 rounded-lg flex items-center justify-center shadow-md transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                    </svg>
                </div>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo $stats['totalServices']; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-teal-500 to-teal-700"></div>
    </div>
</div>
    
<!-- Charts and Quick Actions -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
    <!-- Revenue Chart -->
    <div class="lg:col-span-2 bg-white rounded-2xl shadow-xl p-8 border border-gray-100">
        <div class="flex items-center mb-6">
            <div class="w-10 h-10 bg-gradient-to-br from-purple-500 to-purple-700 rounded-lg flex items-center justify-center mr-3 shadow-md">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                </svg>
            </div>
            <h2 class="text-xl font-bold text-gray-900">Monatlicher Umsatz (12 Monate)</h2>
        </div>
        <div class="h-64">
            <canvas id="revenueChart"></canvas>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="bg-white rounded-2xl shadow-xl p-8 border border-gray-100">
        <div class="flex items-center mb-6">
            <div class="w-10 h-10 bg-gradient-to-br from-admin-500 to-admin-700 rounded-lg flex items-center justify-center mr-3 shadow-md">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
            </div>
            <h2 class="text-xl font-bold text-gray-900">Schnellaktionen</h2>
        </div>
        <div class="space-y-3">
            <a href="/admin/orders" class="group flex items-center p-4 border-2 border-gray-100 rounded-xl hover:border-blue-300 hover:bg-blue-50 transition-all duration-200 card-hover">
                <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-blue-700 rounded-lg flex items-center justify-center mr-3 shadow-md transform group-hover:scale-110 transition-transform">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-900 group-hover:text-blue-700 transition-colors">Bestellungen</h3>
                    <p class="text-xs text-gray-500">Verwalten</p>
                </div>
            </a>

            <a href="/admin/projects" class="group flex items-center p-4 border-2 border-gray-100 rounded-xl hover:border-orange-300 hover:bg-orange-50 transition-all duration-200 card-hover">
                <div class="w-10 h-10 bg-gradient-to-br from-orange-500 to-orange-700 rounded-lg flex items-center justify-center mr-3 shadow-md transform group-hover:scale-110 transition-transform">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-900 group-hover:text-orange-700 transition-colors">Projekt-Management</h3>
                    <p class="text-xs text-gray-500">Meilensteine & Fortschritt</p>
                </div>
            </a>

            <a href="/admin/services" class="group flex items-center p-4 border-2 border-gray-100 rounded-xl hover:border-green-300 hover:bg-green-50 transition-all duration-200 card-hover">
                <div class="w-10 h-10 bg-gradient-to-br from-green-500 to-green-700 rounded-lg flex items-center justify-center mr-3 shadow-md transform group-hover:scale-110 transition-transform">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-900 group-hover:text-green-700 transition-colors">Services</h3>
                    <p class="text-xs text-gray-500">Bearbeiten</p>
                </div>
            </a>

            <a href="/admin/invoices" class="group flex items-center p-4 border-2 border-gray-100 rounded-xl hover:border-purple-300 hover:bg-purple-50 transition-all duration-200 card-hover">
                <div class="w-10 h-10 bg-gradient-to-br from-purple-500 to-purple-700 rounded-lg flex items-center justify-center mr-3 shadow-md transform group-hover:scale-110 transition-transform">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-900 group-hover:text-purple-700 transition-colors">Rechnungen</h3>
                    <p class="text-xs text-gray-500">Ansehen</p>
                </div>
            </a>

            <a href="/admin/users" class="group flex items-center p-4 border-2 border-gray-100 rounded-xl hover:border-indigo-300 hover:bg-indigo-50 transition-all duration-200 card-hover">
                <div class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-indigo-700 rounded-lg flex items-center justify-center mr-3 shadow-md transform group-hover:scale-110 transition-transform">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-900 group-hover:text-indigo-700 transition-colors">Benutzer</h3>
                    <p class="text-xs text-gray-500">Verwalten</p>
                </div>
            </a>
        </div>
    </div>
</div>
    
<!-- Recent Orders -->
<div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
    <div class="px-8 py-6 border-b border-gray-200 bg-gradient-to-r from-gray-50 to-white">
        <div class="flex justify-between items-center">
            <div class="flex items-center">
                <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-blue-700 rounded-lg flex items-center justify-center mr-3 shadow-md">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path>
                    </svg>
                </div>
                <h2 class="text-xl font-bold text-gray-900">Aktuelle Bestellungen</h2>
            </div>
            <a href="/admin/orders" class="inline-flex items-center text-sm font-semibold text-admin-600 hover:text-admin-700 transition-colors">
                Alle anzeigen
                <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                </svg>
            </a>
        </div>
    </div>
        
    <?php if (empty($recentOrders)): ?>
        <div class="p-12 text-center">
            <div class="w-16 h-16 bg-gradient-to-br from-gray-100 to-gray-200 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path>
                </svg>
            </div>
            <p class="text-gray-600 font-medium">Keine Bestellungen vorhanden.</p>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gradient-to-r from-gray-50 to-gray-100">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Kunde</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Projekt</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Service</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Betrag</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Datum</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                    <?php foreach ($recentOrders as $order): ?>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="w-8 h-8 bg-gradient-to-br from-gray-200 to-gray-300 rounded-full flex items-center justify-center mr-3">
                                        <span class="text-xs font-bold text-gray-600"><?php echo strtoupper(substr($order['customer_name'] ?? 'U', 0, 1)); ?></span>
                                    </div>
                                    <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($order['customer_name'] ?? 'Unbekannt'); ?></div>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($order['project_title']); ?></div>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($order['service_name'] ?? 'Unbekannt'); ?></div>
                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($order['service_category'] ?? ''); ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $statusColors = [
                                        'pending' => 'bg-yellow-100 text-yellow-800',
                                        'pending_payment' => 'bg-blue-100 text-blue-800',
                                        'paid' => 'bg-green-100 text-green-800',
                                        'cancelled' => 'bg-red-100 text-red-800',
                                        'completed' => 'bg-purple-100 text-purple-800'
                                    ];
                                    $statusLabels = [
                                        'pending' => 'Ausstehend',
                                        'pending_payment' => 'Zahlung ausstehend',
                                        'paid' => 'Bezahlt',
                                        'cancelled' => 'Storniert',
                                        'completed' => 'Abgeschlossen'
                                    ];
                                    $colorClass = $statusColors[$order['status']] ?? 'bg-gray-100 text-gray-800';
                                    $statusLabel = $statusLabels[$order['status']] ?? $order['status'];
                                    ?>
                                <span class="inline-flex px-3 py-1 text-xs font-bold rounded-full <?php echo $colorClass; ?> shadow-sm">
                                    <?php echo $statusLabel; ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-bold text-gray-900"><?php echo formatPrice($order['total_amount']); ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm text-gray-600"><?php echo formatDate($order['created_at']); ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <a href="/admin/orders/<?php echo $order['id']; ?>" class="inline-flex items-center px-3 py-1.5 bg-gradient-to-r from-admin-500 to-admin-600 text-white text-xs font-semibold rounded-lg hover:from-admin-600 hover:to-admin-700 transition-all duration-200 shadow-sm hover:shadow-md">
                                    Bearbeiten
                                    <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Chart.js for revenue chart -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('revenueChart').getContext('2d');
    
    const chartData = <?php echo json_encode($monthlyRevenue); ?>;
    
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: chartData.map(item => {
                const date = new Date(item.month + '-01');
                return date.toLocaleDateString('de-DE', { month: 'short', year: 'numeric' });
            }),
            datasets: [{
                label: 'Umsatz (€)',
                data: chartData.map(item => parseFloat(item.revenue)),
                borderColor: 'rgb(59, 130, 246)',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return new Intl.NumberFormat('de-DE', {
                                style: 'currency',
                                currency: 'EUR'
                            }).format(value);
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return 'Umsatz: ' + new Intl.NumberFormat('de-DE', {
                                style: 'currency',
                                currency: 'EUR'
                            }).format(context.parsed.y);
                        }
                    }
                }
            }
        }
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>