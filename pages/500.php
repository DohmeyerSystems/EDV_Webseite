<?php
http_response_code(500);

$pageTitle = t('errors.500_page_title');
$pageDescription = t('errors.500_page_description');

ob_start();
?>

<div class="min-h-screen flex items-center justify-center bg-gray-50 py-12 px-4 sm:px-6 lg:px-8">
    <div class="max-w-md w-full text-center">
        <div class="mb-8">
            <h1 class="text-9xl font-bold text-primary-600">500</h1>
            <h2 class="text-2xl font-bold text-gray-900 mt-4"><?php echo t('errors.500_title'); ?></h2>
            <p class="text-gray-600 mt-2">
                <?php echo t('errors.500_message'); ?>
            </p>
        </div>

        <div class="space-y-4">
            <a href="/"
               class="block w-full bg-primary-600 text-white px-6 py-3 rounded-lg font-semibold hover:bg-primary-700 transition-colors">
                <?php echo t('errors.back_home'); ?>
            </a>

            <button onclick="window.location.reload()"
                    class="block w-full border border-primary-600 text-primary-600 px-6 py-3 rounded-lg font-semibold hover:bg-primary-50 transition-colors">
                <?php echo t('common.retry'); ?>
            </button>
        </div>

        <div class="mt-8 text-sm text-gray-500">
            <p><?php echo t('errors.need_help'); ?> <a href="mailto:<?php echo SITE_EMAIL; ?>" class="text-primary-600 hover:text-primary-500"><?php echo t('errors.contact_us'); ?></a></p>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>