<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
$services = getServices();
$selectedService = null;

if (isset($_GET['service'])) {
    $selectedService = getService($_GET['service']);
}

// Load user billing address if logged in
$userBillingAddress = null;
$currentUser = null;
if (isset($_SESSION['user_id'])) {
    try {
        $db = getDB();

        // Get user data
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

        // Get billing address from database
        $stmt = $db->prepare("SELECT * FROM user_billing_addresses WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $userBillingAddress = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log('Error loading user data: ' . $e->getMessage());
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $serviceId = $_POST['serviceId'] ?? '';
    $projectTitle = sanitizeInput($_POST['projectTitle'] ?? '');
    $projectDescription = sanitizeInput($_POST['projectDescription'] ?? '');
    $amount = floatval($_POST['amount'] ?? 0);

    // Customer info
    $customerInfo = [
        'firstName' => sanitizeInput($_POST['firstName'] ?? ''),
        'lastName' => sanitizeInput($_POST['lastName'] ?? ''),
        'email' => sanitizeInput($_POST['email'] ?? ''),
        'company' => sanitizeInput($_POST['company'] ?? ''),
        'street' => sanitizeInput($_POST['street'] ?? ''),
        'city' => sanitizeInput($_POST['city'] ?? ''),
        'zip' => sanitizeInput($_POST['zip'] ?? ''),
        'country' => sanitizeInput($_POST['country'] ?? 'DE'),
        'phone' => sanitizeInput($_POST['phone'] ?? '')
    ];

    $requiredFields = ['serviceId', 'projectTitle', 'amount'];
    $requiredCustomerFields = ['firstName', 'lastName', 'email', 'street', 'city', 'zip', 'country'];

    $turnstileToken = $_POST['cf-turnstile-response'] ?? '';
    if (!verifyTurnstile($turnstileToken, $_SERVER['REMOTE_ADDR'] ?? '')) {
        $error = 'Bitte bestätigen Sie, dass Sie kein Roboter sind.';
    }

    $errors = validateRequired($requiredFields, $_POST);
    $customerErrors = validateRequired($requiredCustomerFields, $customerInfo);

    if (!empty($error)) {
        // Turnstile failed – skip further validation
    } elseif (!empty($errors)) {
        $error = t('order.error_project_fields') . implode(', ', $errors);
    } elseif (!empty($customerErrors)) {
        $error = t('order.error_customer_fields') . implode(', ', $customerErrors);
    } elseif (!validateEmail($customerInfo['email'])) {
        $error = t('order.error_invalid_email');
    } elseif ($amount <= 0) {
        $error = t('order.error_invalid_amount');
    } else {
        try {
            // Create quote request instead of order
            $orderId = createQuoteRequest($serviceId, $projectTitle, $projectDescription, $amount, $customerInfo);
            $success = t('order.success_quote');
        } catch (Exception $e) {
            $error = t('order.error_create_quote') . $e->getMessage();
        }
    }
}

$pageTitle = t('order.page_title');
$pageDescription = t('order.page_description');

$extraHead = defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)
    ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
    : '';

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-16 md:py-20 relative overflow-hidden">
    <!-- Decorative top gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <!-- Animated background shapes -->
    <div class="absolute inset-0 overflow-hidden opacity-10">
        <div class="absolute -top-1/2 -right-1/2 w-full h-full bg-gradient-to-br from-primary-400 to-transparent rounded-full blur-3xl animate-pulse"></div>
        <div class="absolute -bottom-1/2 -left-1/2 w-full h-full bg-gradient-to-tr from-primary-600 to-transparent rounded-full blur-3xl animate-pulse" style="animation-delay: 2s;"></div>
    </div>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center">
            <!-- Badge -->
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-4 border border-white/20 shadow-lg">
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M3 1a1 1 0 000 2h1.22l.305 1.222a.997.997 0 00.01.042l1.358 5.43-.893.892C3.74 11.846 4.632 14 6.414 14H15a1 1 0 000-2H6.414l1-1H14a1 1 0 00.894-.553l3-6A1 1 0 0017 3H6.28l-.31-1.243A1 1 0 005 1H3zM16 16.5a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zM6.5 18a1.5 1.5 0 100-3 1.5 1.5 0 000 3z"></path>
                </svg>
                <?php echo t('order.hero_badge'); ?>
            </div>

            <h1 class="text-3xl md:text-4xl lg:text-5xl font-bold mb-4 leading-tight">
                <?php echo t('order.hero_title_1'); ?>
                <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                    <?php echo t('order.hero_title_2'); ?>
                </span>
            </h1>

            <p class="text-lg md:text-xl text-gray-200 max-w-2xl mx-auto">
                <?php echo t('order.hero_subtitle'); ?>
            </p>
        </div>
    </div>

    <!-- Decorative bottom wave -->
    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-8 md:h-12" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12">

    <?php if ($error): ?>
        <div class="mb-8 rounded-xl bg-gradient-to-r from-red-50 to-red-100 p-5 border-l-4 border-red-500 shadow-lg">
            <div class="flex items-start">
                <svg class="w-6 h-6 text-red-500 mr-3 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                </svg>
                <div class="text-sm font-medium text-red-800"><?php echo htmlspecialchars($error); ?></div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="mb-8 rounded-xl bg-gradient-to-r from-green-50 to-green-100 p-5 border-l-4 border-green-500 shadow-lg">
            <div class="flex items-start">
                <svg class="w-6 h-6 text-green-500 mr-3 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                </svg>
                <div class="text-sm font-medium text-green-800"><?php echo htmlspecialchars($success); ?></div>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" class="space-y-8">
        <!-- Service Selection -->
        <div class="bg-white shadow-xl rounded-2xl p-8 border border-gray-100 relative overflow-hidden group">
            <!-- Decorative gradient background -->
            <div class="absolute inset-0 bg-gradient-to-br from-primary-50/50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>

            <div class="relative z-10">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 bg-gradient-to-br from-primary-500 to-primary-700 rounded-xl flex items-center justify-center mr-4 shadow-lg">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900"><?php echo t('order.service_title'); ?></h2>
                        <p class="text-sm text-gray-600"><?php echo t('order.service_subtitle'); ?></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    <?php foreach ($services as $service): ?>
                        <label class="cursor-pointer block group/card">
                            <input type="radio" name="serviceId" value="<?php echo $service['id']; ?>"
                                   class="sr-only peer"
                                   <?php echo ($selectedService && $selectedService['id'] == $service['id']) ? 'checked' : ''; ?>
                                   onchange="updateServiceDetails(<?php echo htmlspecialchars(json_encode($service)); ?>)">
                            <div class="relative border-2 border-gray-200 rounded-xl p-5 peer-checked:border-primary-500 peer-checked:shadow-lg peer-checked:shadow-primary-200 transition-all duration-300 hover:shadow-xl hover:border-primary-300 hover:-translate-y-1 bg-white">
                                <!-- Selected indicator -->
                                <div class="service-indicator absolute top-3 right-3 w-6 h-6 rounded-full border-2 border-gray-300 transition-all duration-200 flex items-center justify-center">
                                    <svg class="service-indicator-check w-4 h-4 text-white opacity-0 transition-opacity" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                                    </svg>
                                </div>

                                <!-- Category Badge -->
                                <div class="mb-3">
                                    <span class="inline-flex items-center px-3 py-1 text-xs font-semibold text-primary-700 bg-gradient-to-r from-primary-100 to-primary-200 rounded-full shadow-sm">
                                        <?php echo htmlspecialchars($service['category']); ?>
                                    </span>
                                </div>

                                <h3 class="font-bold text-gray-900 mb-2 text-lg"><?php echo htmlspecialchars($service['name']); ?></h3>
                                <p class="text-sm text-gray-600 mb-4 leading-relaxed"><?php echo htmlspecialchars($service['description']); ?></p>

                                <!-- Price -->
                                <div class="flex items-baseline mt-auto pt-3 border-t border-gray-100">
                                    <span class="text-sm text-gray-500 mr-1"><?php echo t('order.price_from'); ?></span>
                                    <span class="text-xl font-bold bg-gradient-to-r from-primary-600 to-primary-700 bg-clip-text text-transparent"><?php echo formatPrice($service['base_price']); ?></span>
                                </div>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Project Details -->
        <div class="bg-white shadow-xl rounded-2xl p-8 border border-gray-100 relative overflow-hidden group">
            <!-- Decorative gradient background -->
            <div class="absolute inset-0 bg-gradient-to-br from-green-50/50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>

            <div class="relative z-10">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 bg-gradient-to-br from-green-500 to-green-700 rounded-xl flex items-center justify-center mr-4 shadow-lg">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900"><?php echo t('order.project_title'); ?></h2>
                        <p class="text-sm text-gray-600"><?php echo t('order.project_subtitle'); ?></p>
                    </div>
                </div>

                <div class="space-y-6">
                    <div>
                        <label for="projectTitle" class="block text-sm font-semibold text-gray-700 mb-2">
                            <?php echo t('order.project_name'); ?> *
                        </label>
                        <input type="text" id="projectTitle" name="projectTitle" required
                               class="block w-full px-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                               placeholder="<?php echo t('order.project_name_placeholder'); ?>"
                               value="<?php echo htmlspecialchars($_POST['projectTitle'] ?? ''); ?>">
                    </div>

                    <div>
                        <label for="projectDescription" class="block text-sm font-semibold text-gray-700 mb-2">
                            <?php echo t('order.project_description'); ?>
                        </label>
                        <textarea id="projectDescription" name="projectDescription" rows="5"
                                  class="block w-full px-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300 resize-none"
                                  placeholder="<?php echo t('order.project_description_placeholder'); ?>"><?php echo htmlspecialchars($_POST['projectDescription'] ?? ''); ?></textarea>
                    </div>

                    <div>
                        <label for="amount" class="block text-sm font-semibold text-gray-700 mb-2">
                            <?php echo t('order.project_budget'); ?> *
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                            <input type="number" id="amount" name="amount" required min="0" step="0.01"
                                   class="block w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                                   placeholder="0.00"
                                   value="<?php echo htmlspecialchars($_POST['amount'] ?? ($selectedService['base_price'] ?? '')); ?>">
                        </div>
                        <p class="mt-2 text-sm text-gray-500 flex items-center">
                            <svg class="w-4 h-4 mr-1 text-primary-500" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                            </svg>
                            <?php echo t('order.budget_info'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Customer Information -->
        <div class="bg-white shadow-xl rounded-2xl p-8 border border-gray-100 relative overflow-hidden group">
            <!-- Decorative gradient background -->
            <div class="absolute inset-0 bg-gradient-to-br from-blue-50/50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>

            <div class="relative z-10">
                <div class="flex items-center mb-6">
                    <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center mr-4 shadow-lg">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold text-gray-900"><?php echo t('order.billing_title'); ?></h2>
                        <p class="text-sm text-gray-600"><?php echo t('order.billing_subtitle'); ?></p>
                    </div>
                </div>

                <?php if ($currentUser && $userBillingAddress): ?>
                    <div class="mb-6 p-4 bg-gradient-to-r from-green-50 to-green-100 rounded-xl border-l-4 border-green-500 shadow-md">
                        <p class="text-sm font-medium text-green-800 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                            </svg>
                            <?php echo t('order.billing_loaded'); ?>
                        </p>
                    </div>
                <?php elseif ($currentUser): ?>
                    <div class="mb-6 p-4 bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl border-l-4 border-blue-500 shadow-md">
                        <p class="text-sm font-medium text-blue-800 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                            </svg>
                            <?php echo t('order.billing_use_account'); ?>
                        </p>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="firstName" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.first_name'); ?> *</label>
                        <input type="text" id="firstName" name="firstName" required
                               class="block w-full px-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                               value="<?php echo htmlspecialchars($_POST['firstName'] ?? ($currentUser['first_name'] ?? '')); ?>">
                    </div>

                    <div>
                        <label for="lastName" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.last_name'); ?> *</label>
                        <input type="text" id="lastName" name="lastName" required
                               class="block w-full px-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                               value="<?php echo htmlspecialchars($_POST['lastName'] ?? ($currentUser['last_name'] ?? '')); ?>">
                    </div>

                    <div class="md:col-span-2">
                        <label for="email" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.email'); ?> *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                            </div>
                            <input type="email" id="email" name="email" required
                                   class="block w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ($currentUser['email'] ?? '')); ?>">
                        </div>
                    </div>

                    <div class="md:col-span-2">
                        <label for="company" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.company'); ?></label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                                </svg>
                            </div>
                            <input type="text" id="company" name="company"
                                   class="block w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                                   value="<?php echo htmlspecialchars($_POST['company'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="md:col-span-2">
                        <label for="street" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.street'); ?> *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                                </svg>
                            </div>
                            <input type="text" id="street" name="street" required
                                   class="block w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                                   value="<?php echo htmlspecialchars($_POST['street'] ?? ($userBillingAddress['street'] ?? '')); ?>">
                        </div>
                    </div>

                    <div>
                        <label for="zip" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.zip'); ?> *</label>
                        <input type="text" id="zip" name="zip" required
                               class="block w-full px-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                               value="<?php echo htmlspecialchars($_POST['zip'] ?? ($userBillingAddress['zip'] ?? '')); ?>">
                    </div>

                    <div>
                        <label for="city" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.city'); ?> *</label>
                        <input type="text" id="city" name="city" required
                               class="block w-full px-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                               value="<?php echo htmlspecialchars($_POST['city'] ?? ($userBillingAddress['city'] ?? '')); ?>">
                    </div>

                    <div>
                        <label for="country" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.country'); ?> *</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                            </div>
                            <select id="country" name="country" required
                                    class="block w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300 appearance-none bg-white">
                                <?php $selectedCountry = $_POST['country'] ?? ($userBillingAddress['country'] ?? 'DE'); ?>
                                <option value="DE" <?php echo $selectedCountry === 'DE' ? 'selected' : ''; ?>><?php echo t('order.country_de'); ?></option>
                                <option value="AT" <?php echo $selectedCountry === 'AT' ? 'selected' : ''; ?>><?php echo t('order.country_at'); ?></option>
                                <option value="CH" <?php echo $selectedCountry === 'CH' ? 'selected' : ''; ?>><?php echo t('order.country_ch'); ?></option>
                                <option value="LU" <?php echo $selectedCountry === 'LU' ? 'selected' : ''; ?>><?php echo t('order.country_lu'); ?></option>
                                <option value="NL" <?php echo $selectedCountry === 'NL' ? 'selected' : ''; ?>><?php echo t('order.country_nl'); ?></option>
                                <option value="BE" <?php echo $selectedCountry === 'BE' ? 'selected' : ''; ?>><?php echo t('order.country_be'); ?></option>
                            </select>
                            <div class="absolute inset-y-0 right-0 pr-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label for="phone" class="block text-sm font-semibold text-gray-700 mb-2"><?php echo t('order.phone'); ?></label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                </svg>
                            </div>
                            <input type="tel" id="phone" name="phone"
                                   class="block w-full pl-12 pr-4 py-3 border-2 border-gray-200 rounded-xl shadow-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500 transition-all duration-200 hover:border-gray-300"
                                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Submit -->
        <div class="flex flex-col items-center gap-4 pt-8 border-t-2 border-gray-100">
            <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
            <div class="flex flex-col items-center gap-2 w-full">
                <div class="cf-turnstile"
                     data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY); ?>"
                     data-theme="light"
                     data-size="normal"
                     data-appearance="always"
                     data-execution="render"
                     data-callback="onTurnstileSuccess"
                     data-error-callback="onTurnstileError"
                     data-expired-callback="onTurnstileExpired"></div>
                <p id="turnstile-error" class="hidden text-sm text-red-600 text-center">
                    Das CAPTCHA konnte nicht geladen werden. Bitte laden Sie die Seite neu oder deaktivieren Sie Ihren Adblocker.
                </p>
            </div>
            <?php endif; ?>
            <div class="flex flex-col sm:flex-row justify-end gap-4 w-full">
            <a href="/services"
               class="group inline-flex items-center justify-center px-8 py-4 border-2 border-gray-300 rounded-xl text-gray-700 font-semibold hover:border-gray-400 hover:bg-gray-50 transition-all duration-200 shadow-md hover:shadow-lg">
                <svg class="w-5 h-5 mr-2 group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                <?php echo t('order.back_to_services'); ?>
            </a>
            <button type="submit"
                    class="group inline-flex items-center justify-center px-8 py-4 bg-gradient-to-r from-primary-600 to-primary-700 text-white font-bold rounded-xl hover:from-primary-700 hover:to-primary-800 focus:outline-none focus:ring-4 focus:ring-primary-300 transition-all duration-200 shadow-lg hover:shadow-xl transform hover:scale-105">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <?php echo t('order.submit_order'); ?>
                <svg class="w-5 h-5 ml-2 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path>
                </svg>
            </button>
            </div>
        </div>
    </form>
</div>

<style>
/* Service selection indicator styling */
label:has(input[type="radio"]:checked) .service-indicator {
    border-color: rgb(59, 130, 246); /* primary-500 / blue-500 */
    background-color: rgb(59, 130, 246);
}
label:has(input[type="radio"]:checked) .service-indicator-check {
    opacity: 1;
}
</style>

<script>
function updateServiceDetails(service) {
    const amountField = document.getElementById('amount');
    if (amountField && service.base_price) {
        amountField.value = service.base_price;
        amountField.min = service.base_price;
    }
}

// Auto-fill user data if logged in
<?php if ($currentUser): ?>
document.addEventListener('DOMContentLoaded', function() {
    // Billing address data is already loaded server-side and pre-filled in form fields
    console.log('User billing address loaded automatically');
});
<?php endif; ?>
</script>

<?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
<script>
function onTurnstileSuccess(token) {
    document.getElementById('turnstile-error').classList.add('hidden');
}
function onTurnstileError(errorCode) {
    document.getElementById('turnstile-error').classList.remove('hidden');
    console.error('[Turnstile] Error:', errorCode);
}
function onTurnstileExpired() {
    document.getElementById('turnstile-error').classList.remove('hidden');
}
setTimeout(function() {
    if (typeof turnstile === 'undefined') {
        document.getElementById('turnstile-error').classList.remove('hidden');
    }
}, 5000);
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>