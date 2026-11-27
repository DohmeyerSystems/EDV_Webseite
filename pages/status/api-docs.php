<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/StatusService.php';

$statusService = new StatusService();
$settings = $statusService->getSettings();

$baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];

$pageTitle = 'Status API Dokumentation';
$pageDescription = 'API-Dokumentation für die Integration des Status-Systems';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription); ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/styles/github-dark.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js"></script>
    <style>
        .code-block {
            background: #0d1117;
            border-radius: 8px;
            overflow: hidden;
        }
        .code-block pre {
            margin: 0;
            padding: 1rem;
            overflow-x: auto;
        }
        .code-block code {
            font-family: 'JetBrains Mono', 'Fira Code', monospace;
            font-size: 0.875rem;
        }
        .method-badge {
            font-family: monospace;
            font-weight: bold;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
        }
        .method-get { background: #22c55e; color: white; }
        .method-post { background: #3b82f6; color: white; }
        .method-put { background: #f59e0b; color: white; }
        .method-delete { background: #ef4444; color: white; }
        .sidebar-link.active {
            background: rgba(59, 130, 246, 0.1);
            border-left: 3px solid #3b82f6;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Header -->
    <header class="bg-white border-b border-gray-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <a href="/status" class="flex items-center">
                        <span class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($settings['company_name'] ?? 'Dohmeyer Systems'); ?></span>
                    </a>
                    <span class="text-gray-300">|</span>
                    <span class="text-gray-600 font-medium">API Dokumentation</span>
                </div>
                <nav class="flex items-center space-x-4">
                    <a href="/status" class="text-gray-600 hover:text-gray-900">Status</a>
                    <a href="https://github.com" target="_blank" class="text-gray-600 hover:text-gray-900">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/>
                        </svg>
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex gap-8">
            <!-- Sidebar -->
            <aside class="w-64 flex-shrink-0 hidden lg:block">
                <nav class="sticky top-24 space-y-1">
                    <p class="px-3 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wider">Einführung</p>
                    <a href="#overview" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Übersicht</a>
                    <a href="#authentication" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Authentifizierung</a>
                    <a href="#rate-limits" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Rate Limits</a>

                    <p class="px-3 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wider mt-6">Endpoints</p>
                    <a href="#status-summary" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Status Übersicht</a>
                    <a href="#services" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Dienste</a>
                    <a href="#incidents" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Vorfälle</a>
                    <a href="#maintenance" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Wartungen</a>

                    <p class="px-3 py-2 text-xs font-semibold text-gray-500 uppercase tracking-wider mt-6">Integrationen</p>
                    <a href="#webhooks" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Webhooks</a>
                    <a href="#badges" class="sidebar-link block px-3 py-2 text-gray-700 hover:bg-gray-100 rounded-lg">Status Badges</a>
                </nav>
            </aside>

            <!-- Main Content -->
            <main class="flex-1 min-w-0">
                <!-- Overview -->
                <section id="overview" class="mb-12">
                    <h1 class="text-3xl font-bold text-gray-900 mb-4">Status API</h1>
                    <p class="text-lg text-gray-600 mb-6">
                        Die Status API ermöglicht Ihnen den Zugriff auf Echtzeit-Statusinformationen aller überwachten Dienste.
                        Integrieren Sie den Systemstatus in Ihre eigenen Anwendungen, Dashboards oder Monitoring-Tools.
                    </p>

                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
                        <div class="flex items-start">
                            <svg class="w-5 h-5 text-blue-600 mt-0.5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <div>
                                <h4 class="font-semibold text-blue-900">Base URL</h4>
                                <code class="text-blue-700"><?php echo $baseUrl; ?>/api/status</code>
                            </div>
                        </div>
                    </div>

                    <h3 class="text-xl font-semibold text-gray-900 mb-3">Schnellstart</h3>
                    <div class="code-block">
                        <pre><code class="language-bash"># Aktuelle Status-Übersicht abrufen
curl <?php echo $baseUrl; ?>/api/status/summary

# Status eines bestimmten Dienstes
curl <?php echo $baseUrl; ?>/api/status/services/website</code></pre>
                    </div>
                </section>

                <!-- Authentication -->
                <section id="authentication" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Authentifizierung</h2>
                    <p class="text-gray-600 mb-4">
                        Öffentliche Endpoints (Status lesen) erfordern keine Authentifizierung.
                        Für administrative Aktionen (Incidents erstellen, Status ändern) ist ein API-Key erforderlich.
                    </p>

                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                            <h4 class="font-semibold text-gray-900">API-Key Header</h4>
                        </div>
                        <div class="p-4">
                            <div class="code-block">
                                <pre><code class="language-bash">curl -H "X-API-Key: your-api-key" \
     -H "Content-Type: application/json" \
     <?php echo $baseUrl; ?>/api/status/incidents</code></pre>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="bg-green-50 border border-green-200 rounded-lg p-4">
                            <h4 class="font-semibold text-green-900 mb-2">Öffentlich (Kein Key)</h4>
                            <ul class="text-sm text-green-700 space-y-1">
                                <li>GET /api/status/summary</li>
                                <li>GET /api/status/services</li>
                                <li>GET /api/status/incidents</li>
                                <li>GET /api/status/maintenance</li>
                            </ul>
                        </div>
                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                            <h4 class="font-semibold text-yellow-900 mb-2">Authentifiziert (API-Key)</h4>
                            <ul class="text-sm text-yellow-700 space-y-1">
                                <li>POST /api/status/incidents</li>
                                <li>PUT /api/status/services/{id}</li>
                                <li>POST /api/status/run-checks</li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- Rate Limits -->
                <section id="rate-limits" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Rate Limits</h2>
                    <p class="text-gray-600 mb-4">
                        Um die API-Verfügbarkeit für alle Nutzer sicherzustellen, gelten folgende Limits:
                    </p>

                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Endpoint-Typ</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Limit</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Zeitraum</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <tr>
                                    <td class="px-6 py-4 text-gray-900">Öffentliche Endpoints</td>
                                    <td class="px-6 py-4 text-gray-600">100 Anfragen</td>
                                    <td class="px-6 py-4 text-gray-600">Pro Minute</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 text-gray-900">Authentifizierte Endpoints</td>
                                    <td class="px-6 py-4 text-gray-600">300 Anfragen</td>
                                    <td class="px-6 py-4 text-gray-600">Pro Minute</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Status Summary -->
                <section id="status-summary" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Status Übersicht</h2>

                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="method-badge method-get">GET</span>
                                <code class="text-gray-700">/api/status/summary</code>
                            </div>
                            <span class="text-sm text-gray-500">Öffentlich</span>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Gibt eine Zusammenfassung des aktuellen Systemstatus zurück, inklusive aller Dienste, aktiven Vorfälle und geplanten Wartungen.</p>

                            <h4 class="font-semibold text-gray-900 mb-2">Response</h4>
                            <div class="code-block">
                                <pre><code class="language-json">{
  "overall_status": "operational",
  "services": [
    {
      "id": 1,
      "name": "Website",
      "slug": "website",
      "current_status": "operational",
      "response_time_ms": 245,
      "uptime_percentage": 99.98
    }
  ],
  "active_incidents": [],
  "active_maintenance": [],
  "upcoming_maintenance": [],
  "overall_uptime": 99.95
}</code></pre>
                            </div>
                        </div>
                    </div>

                    <h3 class="text-lg font-semibold text-gray-900 mb-3">Status-Werte</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div class="bg-green-50 border border-green-200 rounded-lg p-4">
                            <div class="flex items-center mb-2">
                                <div class="w-3 h-3 rounded-full bg-green-500 mr-2"></div>
                                <code class="text-green-800">operational</code>
                            </div>
                            <p class="text-sm text-green-700">Dienst funktioniert einwandfrei</p>
                        </div>
                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                            <div class="flex items-center mb-2">
                                <div class="w-3 h-3 rounded-full bg-yellow-500 mr-2"></div>
                                <code class="text-yellow-800">degraded</code>
                            </div>
                            <p class="text-sm text-yellow-700">Eingeschränkte Leistung</p>
                        </div>
                        <div class="bg-orange-50 border border-orange-200 rounded-lg p-4">
                            <div class="flex items-center mb-2">
                                <div class="w-3 h-3 rounded-full bg-orange-500 mr-2"></div>
                                <code class="text-orange-800">partial_outage</code>
                            </div>
                            <p class="text-sm text-orange-700">Teilweiser Ausfall</p>
                        </div>
                        <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                            <div class="flex items-center mb-2">
                                <div class="w-3 h-3 rounded-full bg-red-500 mr-2"></div>
                                <code class="text-red-800">major_outage</code>
                            </div>
                            <p class="text-sm text-red-700">Schwerer Ausfall</p>
                        </div>
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                            <div class="flex items-center mb-2">
                                <div class="w-3 h-3 rounded-full bg-blue-500 mr-2"></div>
                                <code class="text-blue-800">maintenance</code>
                            </div>
                            <p class="text-sm text-blue-700">Wartungsarbeiten</p>
                        </div>
                    </div>
                </section>

                <!-- Services -->
                <section id="services" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Dienste</h2>

                    <!-- GET Services -->
                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="method-badge method-get">GET</span>
                                <code class="text-gray-700">/api/status/services</code>
                            </div>
                            <span class="text-sm text-gray-500">Öffentlich</span>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Gibt alle öffentlichen Dienste mit aktuellem Status zurück.</p>

                            <h4 class="font-semibold text-gray-900 mb-2">Response</h4>
                            <div class="code-block">
                                <pre><code class="language-json">{
  "services": [
    {
      "id": 1,
      "name": "Website",
      "slug": "website",
      "description": "Haupt-Website",
      "category": "core",
      "current_status": "operational",
      "response_time_ms": 245,
      "last_check_at": "2024-01-15T14:30:00Z",
      "uptime_percentage": 99.98
    }
  ]
}</code></pre>
                            </div>
                        </div>
                    </div>

                    <!-- GET Single Service -->
                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="method-badge method-get">GET</span>
                                <code class="text-gray-700">/api/status/services/{slug}</code>
                            </div>
                            <span class="text-sm text-gray-500">Öffentlich</span>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Gibt detaillierte Informationen zu einem einzelnen Dienst zurück, inklusive Uptime-Historie.</p>

                            <h4 class="font-semibold text-gray-900 mb-2">Parameter</h4>
                            <table class="min-w-full mb-4">
                                <tbody class="divide-y divide-gray-200">
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">slug</code></td>
                                        <td class="py-2 pr-4 text-gray-500">string</td>
                                        <td class="py-2 text-gray-600">Eindeutiger Slug des Dienstes</td>
                                    </tr>
                                </tbody>
                            </table>

                            <h4 class="font-semibold text-gray-900 mb-2">Response</h4>
                            <div class="code-block">
                                <pre><code class="language-json">{
  "service": {
    "id": 1,
    "name": "Website",
    "slug": "website",
    "current_status": "operational",
    "uptime_history": [
      {
        "date": "2024-01-15",
        "uptime_percentage": 100,
        "worst_status": "operational"
      }
    ]
  }
}</code></pre>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Incidents -->
                <section id="incidents" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Vorfälle (Incidents)</h2>

                    <!-- GET Incidents -->
                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="method-badge method-get">GET</span>
                                <code class="text-gray-700">/api/status/incidents</code>
                            </div>
                            <span class="text-sm text-gray-500">Öffentlich</span>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Gibt alle öffentlichen Vorfälle zurück.</p>

                            <h4 class="font-semibold text-gray-900 mb-2">Query Parameter</h4>
                            <table class="min-w-full mb-4">
                                <tbody class="divide-y divide-gray-200">
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">status</code></td>
                                        <td class="py-2 pr-4 text-gray-500">string</td>
                                        <td class="py-2 text-gray-600">Filter: investigating, identified, monitoring, resolved</td>
                                    </tr>
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">limit</code></td>
                                        <td class="py-2 pr-4 text-gray-500">integer</td>
                                        <td class="py-2 text-gray-600">Anzahl der Ergebnisse (max. 100)</td>
                                    </tr>
                                </tbody>
                            </table>

                            <h4 class="font-semibold text-gray-900 mb-2">Response</h4>
                            <div class="code-block">
                                <pre><code class="language-json">{
  "incidents": [
    {
      "id": 1,
      "title": "API Verbindungsprobleme",
      "slug": "api-verbindungsprobleme-a1b2c3",
      "status": "investigating",
      "impact": "minor",
      "message": "Wir untersuchen erhöhte Latenzen bei API-Anfragen.",
      "started_at": "2024-01-15T14:00:00Z",
      "resolved_at": null,
      "affected_services": ["API", "Website"],
      "updates": [
        {
          "status": "investigating",
          "message": "Problem identifiziert, arbeiten an Lösung.",
          "created_at": "2024-01-15T14:15:00Z"
        }
      ]
    }
  ]
}</code></pre>
                            </div>
                        </div>
                    </div>

                    <!-- POST Incident -->
                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="method-badge method-post">POST</span>
                                <code class="text-gray-700">/api/status/incidents</code>
                            </div>
                            <span class="text-sm text-yellow-600 font-medium">API-Key erforderlich</span>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Erstellt einen neuen Vorfall.</p>

                            <h4 class="font-semibold text-gray-900 mb-2">Request Body</h4>
                            <div class="code-block mb-4">
                                <pre><code class="language-json">{
  "title": "API Verbindungsprobleme",
  "status": "investigating",
  "impact": "minor",
  "message": "Wir untersuchen erhöhte Latenzen.",
  "service_ids": [1, 2],
  "notify_subscribers": true
}</code></pre>
                            </div>

                            <h4 class="font-semibold text-gray-900 mb-2">Parameter</h4>
                            <table class="min-w-full mb-4 text-sm">
                                <thead>
                                    <tr class="border-b border-gray-200">
                                        <th class="text-left py-2 pr-4 font-semibold text-gray-700">Parameter</th>
                                        <th class="text-left py-2 pr-4 font-semibold text-gray-700">Typ</th>
                                        <th class="text-left py-2 pr-4 font-semibold text-gray-700">Pflicht</th>
                                        <th class="text-left py-2 font-semibold text-gray-700">Beschreibung</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">title</code></td>
                                        <td class="py-2 pr-4 text-gray-500">string</td>
                                        <td class="py-2 pr-4 text-green-600">Ja</td>
                                        <td class="py-2 text-gray-600">Titel des Vorfalls</td>
                                    </tr>
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">status</code></td>
                                        <td class="py-2 pr-4 text-gray-500">string</td>
                                        <td class="py-2 pr-4 text-gray-400">Nein</td>
                                        <td class="py-2 text-gray-600">investigating, identified, monitoring, resolved</td>
                                    </tr>
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">impact</code></td>
                                        <td class="py-2 pr-4 text-gray-500">string</td>
                                        <td class="py-2 pr-4 text-gray-400">Nein</td>
                                        <td class="py-2 text-gray-600">none, minor, major, critical</td>
                                    </tr>
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">message</code></td>
                                        <td class="py-2 pr-4 text-gray-500">string</td>
                                        <td class="py-2 pr-4 text-green-600">Ja</td>
                                        <td class="py-2 text-gray-600">Beschreibung des Vorfalls</td>
                                    </tr>
                                    <tr>
                                        <td class="py-2 pr-4"><code class="text-blue-600">service_ids</code></td>
                                        <td class="py-2 pr-4 text-gray-500">array</td>
                                        <td class="py-2 pr-4 text-gray-400">Nein</td>
                                        <td class="py-2 text-gray-600">IDs der betroffenen Dienste</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <!-- Maintenance -->
                <section id="maintenance" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Geplante Wartungen</h2>

                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <span class="method-badge method-get">GET</span>
                                <code class="text-gray-700">/api/status/maintenance</code>
                            </div>
                            <span class="text-sm text-gray-500">Öffentlich</span>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Gibt alle geplanten und aktiven Wartungen zurück.</p>

                            <h4 class="font-semibold text-gray-900 mb-2">Response</h4>
                            <div class="code-block">
                                <pre><code class="language-json">{
  "maintenance": [
    {
      "id": 1,
      "title": "Datenbank-Update",
      "slug": "datenbank-update-x1y2z3",
      "status": "scheduled",
      "description": "Geplantes Datenbank-Upgrade auf Version 15.",
      "scheduled_start": "2024-01-20T02:00:00Z",
      "scheduled_end": "2024-01-20T04:00:00Z",
      "affected_services": ["Datenbank", "API"]
    }
  ]
}</code></pre>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Webhooks -->
                <section id="webhooks" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Webhooks</h2>
                    <p class="text-gray-600 mb-4">
                        Erhalten Sie Echtzeit-Benachrichtigungen über Statusänderungen per Webhook.
                    </p>

                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                            <h4 class="font-semibold text-gray-900">Webhook Payload</h4>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 mb-4">Bei Statusänderungen wird folgender Payload an Ihre Webhook-URL gesendet:</p>

                            <div class="code-block">
                                <pre><code class="language-json">{
  "event": "status.changed",
  "timestamp": "2024-01-15T14:30:00Z",
  "data": {
    "service": {
      "id": 1,
      "name": "Website",
      "slug": "website"
    },
    "previous_status": "operational",
    "current_status": "degraded",
    "incident": {
      "id": 5,
      "title": "Erhöhte Latenzen"
    }
  }
}</code></pre>
                            </div>

                            <h4 class="font-semibold text-gray-900 mt-6 mb-2">Event-Typen</h4>
                            <ul class="space-y-2 text-gray-600">
                                <li><code class="text-blue-600">status.changed</code> - Service-Status hat sich geändert</li>
                                <li><code class="text-blue-600">incident.created</code> - Neuer Vorfall erstellt</li>
                                <li><code class="text-blue-600">incident.updated</code> - Vorfall aktualisiert</li>
                                <li><code class="text-blue-600">incident.resolved</code> - Vorfall behoben</li>
                                <li><code class="text-blue-600">maintenance.scheduled</code> - Wartung geplant</li>
                                <li><code class="text-blue-600">maintenance.started</code> - Wartung gestartet</li>
                                <li><code class="text-blue-600">maintenance.completed</code> - Wartung abgeschlossen</li>
                            </ul>
                        </div>
                    </div>
                </section>

                <!-- Badges -->
                <section id="badges" class="mb-12">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4">Status Badges</h2>
                    <p class="text-gray-600 mb-4">
                        Binden Sie dynamische Status-Badges in Ihre README oder Website ein.
                    </p>

                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
                        <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                            <h4 class="font-semibold text-gray-900">Badge URLs</h4>
                        </div>
                        <div class="p-4 space-y-4">
                            <div>
                                <p class="text-sm text-gray-600 mb-2">Gesamtstatus:</p>
                                <div class="code-block">
                                    <pre><code class="language-markdown">![Status](<?php echo $baseUrl; ?>/api/status/badge)</code></pre>
                                </div>
                            </div>

                            <div>
                                <p class="text-sm text-gray-600 mb-2">Einzelner Dienst:</p>
                                <div class="code-block">
                                    <pre><code class="language-markdown">![Website Status](<?php echo $baseUrl; ?>/api/status/badge/website)</code></pre>
                                </div>
                            </div>

                            <div>
                                <p class="text-sm text-gray-600 mb-2">Uptime Badge:</p>
                                <div class="code-block">
                                    <pre><code class="language-markdown">![Uptime](<?php echo $baseUrl; ?>/api/status/badge/uptime)</code></pre>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-gray-100 rounded-lg p-4">
                        <h4 class="font-semibold text-gray-900 mb-3">Vorschau</h4>
                        <div class="flex items-center space-x-4">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-500 text-white">
                                Status: Operational
                            </span>
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-green-500 text-white">
                                Uptime: 99.9%
                            </span>
                        </div>
                    </div>
                </section>

                <!-- Support -->
                <section class="bg-blue-50 border border-blue-200 rounded-lg p-6">
                    <h3 class="text-lg font-semibold text-blue-900 mb-2">Hilfe benötigt?</h3>
                    <p class="text-blue-700 mb-4">
                        Bei Fragen zur API-Integration kontaktieren Sie uns gerne.
                    </p>
                    <a href="mailto:support@dohmeyer-systems.de" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                        </svg>
                        Support kontaktieren
                    </a>
                </section>
            </main>
        </div>
    </div>

    <script>
        hljs.highlightAll();

        // Active sidebar link
        const sections = document.querySelectorAll('section[id]');
        const sidebarLinks = document.querySelectorAll('.sidebar-link');

        window.addEventListener('scroll', () => {
            let current = '';
            sections.forEach(section => {
                const sectionTop = section.offsetTop;
                if (scrollY >= sectionTop - 100) {
                    current = section.getAttribute('id');
                }
            });

            sidebarLinks.forEach(link => {
                link.classList.remove('active');
                if (link.getAttribute('href') === '#' + current) {
                    link.classList.add('active');
                }
            });
        });
    </script>
</body>
</html>