<?php
// Static wiring checks for the split between the two reminder types:
// the "please confirm" reminder (REMINDER_TYPE_CANCEL_NOTICE) and the
// appointment reminder (REMINDER_TYPE_APPT) must not share their custom
// subject or body settings.
$root = dirname(__DIR__);
$listener = file_get_contents($root . '/lib/Backend/DavListener.php');
$backend = file_get_contents($root . '/lib/Backend/BackendUtils.php');
$state = file_get_contents($root . '/lib/Controller/StateController.php');
$store = file_get_contents($root . '/src/stores/settings.js');
$ui = file_get_contents($root . '/src/components/settings-v2/SectionEmail.vue');
$de = file_get_contents($root . '/l10n/de.json');

$tests = [
    'confirm reminder subject setting' => str_contains($backend, "public const MAILCONFIRMREMINDERSUBJECT = 'mailConfirmReminderSubject';"),
    'confirm reminder body setting' => str_contains($backend, "public const MAILCONFIRMREMINDERHTML = 'mailConfirmReminderHtml';"),
    'confirm reminder defaults are empty' => str_contains($backend, 'self::MAILCONFIRMREMINDERSUBJECT => ""')
        && str_contains($backend, 'self::MAILCONFIRMREMINDERHTML => ""'),
    'confirm reminder body is sanitized on save' => str_contains($state, 'BackendUtils::MAILCONFIRMREMINDERHTML'),
    'confirm reminder subject is stripped on save' => str_contains($state, 'BackendUtils::MAILCONFIRMREMINDERSUBJECT'),
    'both keys in the store' => str_contains($store, "mailConfirmReminderSubject: ''")
        && str_contains($store, "mailConfirmReminderHtml: ''"),
    'both keys in the settings UI' => str_contains($ui, 'prop-name="mailConfirmReminderSubject"')
        && str_contains($ui, 'prop-name="mailConfirmReminderHtml"'),
    'reminder keys are chosen per type' => str_contains($listener, '$isConfirmReminder = $remType === BackendUtils::REMINDER_TYPE_CANCEL_NOTICE;')
        && str_contains($listener, '? BackendUtils::MAILCONFIRMREMINDERSUBJECT')
        && str_contains($listener, ': BackendUtils::MAILREMINDERSUBJECT;')
        && str_contains($listener, '? BackendUtils::MAILCONFIRMREMINDERHTML')
        && str_contains($listener, ': BackendUtils::MAILREMINDERHTML;'),
    'subject uses the selected key' => str_contains($listener, '$this->customSubject($settings, $reminderSubjectKey, $subject, $mailVars)'),
    'body uses the selected key' => str_contains($listener, '$tmpl, $settings, $reminderBodyKey, $mailVars,'),
    'footer suppression uses the selected key' => str_contains($listener, '$reminderBodyKey, $reminderCancelInserted);'),
    'fallback subjects still differ per type' => str_contains($listener, 'Reminder: please confirm your %s appointment')
        && str_contains($listener, '%s appointment reminder'),
    'german labels for both reminder pairs' => str_contains($de, '"Appointment reminder – HTML"')
        && str_contains($de, '"Confirmation reminder – HTML"'),
];
foreach ($tests as $reason => $passed) {
    if (!$passed) {
        throw new RuntimeException('Wiring missing: ' . $reason);
    }
}
echo "Confirm reminder split smoke tests passed\n";
