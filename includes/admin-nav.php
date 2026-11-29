<?php
// Admin Navigation
?>
<nav class="bg-gray-800 shadow-lg">
    <div class="max-w-7xl mx-auto px-4">
        <div class="flex justify-between h-16">
            <div class="flex">
                <div class="flex-shrink-0 flex items-center">
                    <a href="/admin" class="text-white font-bold text-xl">
                        <i class="fas fa-cog mr-2"></i>Admin Dashboard
                    </a>
                </div>
                <div class="hidden md:ml-6 md:flex md:space-x-8">
                    <a href="/admin" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-home mr-1"></i>Dashboard
                    </a>
                    <a href="/admin/quotes" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-file-invoice mr-1"></i>Angebotsanfragen
                    </a>
                    <a href="/admin/orders" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-shopping-cart mr-1"></i>Bestellverwaltung
                    </a>
                    <a href="/admin/users" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-users mr-1"></i>Benutzerverwaltung
                    </a>
                    <a href="/admin/services" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-tools mr-1"></i>Services
                    </a>
                    <a href="/admin/tickets" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-ticket-alt mr-1"></i>Tickets
                    </a>
                    <a href="/admin/banners" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-bullhorn mr-1"></i>Banner
                    </a>					
                    <a href="/admin/email-settings" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-envelope mr-1"></i>E-Mail
                    </a>
                    <a href="/admin/settings" class="text-gray-300 hover:text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-cog mr-1"></i>Einstellungen
                    </a>
                </div>
            </div>
            <div class="flex items-center">
                <div class="flex items-center space-x-4">
                    <span class="text-gray-300 text-sm">
                        <i class="fas fa-user mr-1"></i>
                        <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Admin'); ?>
                    </span>
                    <a href="/logout" class="bg-red-600 hover:bg-red-700 text-white px-3 py-2 rounded-md text-sm font-medium">
                        <i class="fas fa-sign-out-alt mr-1"></i>Abmelden
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Mobile menu -->
    <div class="md:hidden">
        <div class="px-2 pt-2 pb-3 space-y-1 sm:px-3 bg-gray-700">
            <a href="/admin" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-home mr-2"></i>Dashboard
            </a>
            <a href="/admin/quotes" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-file-invoice mr-2"></i>Angebotsanfragen
            </a>
            <a href="/admin/orders" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-shopping-cart mr-2"></i>Bestellverwaltung
            </a>
            <a href="/admin/users" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-users mr-2"></i>Benutzerverwaltung
            </a>
            <a href="/admin/services" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-tools mr-2"></i>Services
            </a>
            <a href="/admin/tickets" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-ticket-alt mr-2"></i>Tickets
            </a>
            <a href="/admin/banners" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-bullhorn mr-2"></i>Banner
            </a>			
            <a href="/admin/email-settings" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-envelope mr-2"></i>E-Mail
            </a>
            <a href="/admin/settings" class="text-gray-300 hover:text-white block px-3 py-2 rounded-md text-base font-medium">
                <i class="fas fa-cog mr-2"></i>Einstellungen
            </a>
        </div>
    </div>
</nav>