<?php
// Static wiring checks complement the PHP smoke tests and Vue build.
$root = dirname(__DIR__);
$listener = file_get_contents($root . '/lib/Backend/DavListener.php');
$backend = file_get_contents($root . '/lib/Backend/BackendUtils.php');
$state = file_get_contents($root . '/lib/Controller/StateController.php');
$store = file_get_contents($root . '/src/stores/settings.js');
$ui = file_get_contents($root . '/src/components/settings-v2/SectionEmail.vue');
$render = file_get_contents($root . '/mail-test/render.php');
$tests = [
    'button color read by the listener' => str_contains($listener, 'BackendUtils::MAILBUTTONCOLOR'),
    'button color falls back to theming' => str_contains($listener, 'getDefaultColorPrimary()'),
    'button color default' => str_contains($backend, 'self::MAILBUTTONCOLOR => "#f07d00"'),
    'button color validated on save' => str_contains($state, 'BackendUtils::MAILBUTTONCOLOR'),
    'button color in the store' => str_contains($store, "mailButtonColor: '#f07d00'"),
    'button color in settings UI' => str_contains($ui, 'prop-name="mailButtonColor"'),
    'marker splice passes settings' => str_contains($listener, '$this->renderButtonGroup($buttons, $settings)')
        && str_contains($listener, '$cancelTkn, $cancelHtml, $cancelPlain, $settings'),
    'marker path passes settings' => str_contains($listener, '$this->addStyledButtonGroup($template, $confirmationButtons, $settings)'),
    'fallback path passes settings' => str_contains($listener, '$this->addStyledButtonGroup($tmpl, $bookingButtons, $settings)'),
    'reminder path passes settings' => str_contains($listener, '$this->addStyledButtonGroup($tmpl, $reminderButtons, $settings)'),
    'status path passes settings' => str_contains($listener, '], $settings);'),
    'button color in the mail-test fixture' => str_contains($render, 'BackendUtils::MAILBUTTONCOLOR'),
];
foreach ($tests as $reason => $passed) {
    if (!$passed) {
        throw new RuntimeException('Wiring missing: ' . $reason);
    }
}
echo "Mail button color wiring smoke tests passed\n";
