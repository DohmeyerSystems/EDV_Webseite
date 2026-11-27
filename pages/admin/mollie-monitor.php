<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Mollie Payment Monitor - Dohmeyer Systems';
$pageDescription = 'Automatische Überwachung von Mollie-Zahlungen';

ob_start();
?>

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Breadcrumb Navigation -->
    <nav class="mb-6">
        <ol class="flex items-center space-x-2 text-sm text-gray-600">
            <li><a href="/admin" class="hover:text-blue-600">Admin Dashboard</a></li>
            <li><span class="text-gray-400">/</span></li>
            <li class="text-gray-900">Mollie Monitor</li>
        </ol>
    </nav>

    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Mollie Payment Monitor</h1>
        <p class="text-gray-600">Automatische Überwachung und Statusaktualisierung von Mollie-Zahlungen</p>
    </div>
    
    <!-- Status Overview -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-blue-100 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Monitor Status</h3>
                    <p class="text-lg font-semibold text-gray-900" id="monitor-status">Gestartet</p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-green-100 rounded-lg">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Neu bezahlt</h3>
                    <p class="text-lg font-semibold text-gray-900" id="newly-paid-count">0</p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-yellow-100 rounded-lg">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Überwacht</h3>
                    <p class="text-lg font-semibold text-gray-900" id="monitored-count">0</p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-gray-100 rounded-lg">
                    <svg class="w-6 h-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Letzte Prüfung</h3>
                    <p class="text-sm text-gray-900" id="last-check">Nie</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Control Panel -->
    <div class="bg-white rounded-lg shadow mb-8">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-900">Monitor Kontrolle</h2>
        </div>
        <div class="p-6">
            <div class="flex space-x-4">
                <button id="start-monitor" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition-colors">
                    Monitor starten
                </button>
                <button id="stop-monitor" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700 transition-colors">
                    Monitor stoppen
                </button>
                <button id="check-now" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors">
                    Jetzt prüfen
                </button>
            </div>
            <div class="mt-4">
                <label class="flex items-center">
                    <input type="checkbox" id="auto-refresh" checked class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    <span class="ml-2 text-sm text-gray-700">Automatische Aktualisierung (alle 60 Sekunden)</span>
                </label>
            </div>
        </div>
    </div>
    
    <!-- Activity Log -->
    <div class="bg-white rounded-lg shadow">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-900">Aktivitätsprotokoll</h2>
        </div>
        <div class="p-6">
            <div id="activity-log" class="space-y-3 max-h-96 overflow-y-auto">
                <div class="text-gray-500 text-center py-8">
                    Keine Aktivität. Starten Sie den Monitor, um Zahlungen zu überwachen.
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let monitorInterval = null;
let isMonitoring = false;

// Monitor Funktionen
function startMonitor() {
    if (isMonitoring) return;
    
    isMonitoring = true;
    document.getElementById('monitor-status').textContent = 'Aktiv';
    document.getElementById('start-monitor').disabled = true;
    document.getElementById('stop-monitor').disabled = false;
    
    // Sofort prüfen
    checkMolliePayments();
    
    // Alle 60 Sekunden prüfen
    monitorInterval = setInterval(checkMolliePayments, 60000);
    
    addLogEntry('Monitor gestartet - Prüfung alle 60 Sekunden', 'info');
}

function stopMonitor() {
    if (!isMonitoring) return;
    
    isMonitoring = false;
    document.getElementById('monitor-status').textContent = 'Gestoppt';
    document.getElementById('start-monitor').disabled = false;
    document.getElementById('stop-monitor').disabled = true;
    
    if (monitorInterval) {
        clearInterval(monitorInterval);
        monitorInterval = null;
    }
    
    addLogEntry('Monitor gestoppt', 'warning');
}

function checkMolliePayments() {
    fetch('/api/mollie-monitor.php')
        .then(response => response.json())
        .then(data => {
            updateStats(data);
            logResults(data);
            document.getElementById('last-check').textContent = data.timestamp;
        })
        .catch(error => {
            console.error('Monitor Fehler:', error);
            addLogEntry('Fehler bei der Mollie-Prüfung: ' + error.message, 'error');
        });
}

function updateStats(data) {
    document.getElementById('newly-paid-count').textContent = data.newly_paid || 0;
    document.getElementById('monitored-count').textContent = data.checked_orders || 0;
}

function logResults(data) {
    if (data.success) {
        if (data.updates && data.updates.length > 0) {
            data.updates.forEach(update => {
                let message = `Bestellung ${update.order_id}: ${update.old_status} → ${update.new_status}`;
                if (update.invoice_created) {
                    message += ' (Rechnung erstellt)';
                }
                addLogEntry(message, update.new_status === 'paid' ? 'success' : 'warning');
            });
        } else if (data.checked_orders > 0) {
            addLogEntry(`${data.checked_orders} Bestellungen geprüft - keine Updates`, 'info');
        }
        
        if (data.errors && data.errors.length > 0) {
            data.errors.forEach(error => {
                addLogEntry(error, 'error');
            });
        }
    } else {
        addLogEntry('Fehler: ' + data.error, 'error');
    }
}

function addLogEntry(message, type = 'info') {
    const logContainer = document.getElementById('activity-log');
    const timestamp = new Date().toLocaleTimeString();
    
    // Entferne "Keine Aktivität" Nachricht
    if (logContainer.children.length === 1 && logContainer.children[0].textContent.includes('Keine Aktivität')) {
        logContainer.innerHTML = '';
    }
    
    const entry = document.createElement('div');
    entry.className = 'flex items-center space-x-3 p-3 rounded-lg ' + getLogStyle(type);
    
    entry.innerHTML = `
        <div class="flex-shrink-0">
            ${getLogIcon(type)}
        </div>
        <div class="flex-1">
            <div class="text-sm font-medium">${message}</div>
            <div class="text-xs text-gray-500">${timestamp}</div>
        </div>
    `;
    
    logContainer.insertBefore(entry, logContainer.firstChild);
    
    // Begrenze auf 50 Einträge
    while (logContainer.children.length > 50) {
        logContainer.removeChild(logContainer.lastChild);
    }
}

function getLogStyle(type) {
    switch (type) {
        case 'success': return 'bg-green-50 border border-green-200';
        case 'warning': return 'bg-yellow-50 border border-yellow-200';
        case 'error': return 'bg-red-50 border border-red-200';
        default: return 'bg-blue-50 border border-blue-200';
    }
}

function getLogIcon(type) {
    switch (type) {
        case 'success': return '<svg class="w-5 h-5 text-green-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path></svg>';
        case 'warning': return '<svg class="w-5 h-5 text-yellow-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>';
        case 'error': return '<svg class="w-5 h-5 text-red-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path></svg>';
        default: return '<svg class="w-5 h-5 text-blue-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path></svg>';
    }
}

// Event Listeners
document.getElementById('start-monitor').addEventListener('click', startMonitor);
document.getElementById('stop-monitor').addEventListener('click', stopMonitor);
document.getElementById('check-now').addEventListener('click', checkMolliePayments);

// Auto-Start wenn gewünscht
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('auto-refresh').checked) {
        startMonitor();
    }
});

// Cleanup beim Verlassen der Seite
window.addEventListener('beforeunload', function() {
    if (monitorInterval) {
        clearInterval(monitorInterval);
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>