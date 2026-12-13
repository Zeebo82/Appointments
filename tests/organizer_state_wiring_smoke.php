<?php
// Static wiring checks for the organizer notification state notice.
// DavListener cannot be loaded without the Nextcloud server classes, so this
// guards the composition order and the placeholders the settings UI offers.
$root = dirname(__DIR__);
$listener = file_get_contents($root . '/lib/Backend/DavListener.php');
$ui = file_get_contents($root . '/src/components/settings-v2/SectionEmail.vue');
$de = file_get_contents($root . '/l10n/de.json');

$organizerCall = strpos($listener, '$this->organizerNotificationState(');
$subject = strpos($listener, 'BackendUtils::MAILORGANIZERSUBJECT', $organizerCall === false ? 0 : $organizerCall);
$customBody = strpos($listener, 'BackendUtils::MAILORGANIZERHTML, $orgVars', $organizerCall === false ? 0 : $organizerCall);

$tests = [
    'state helper is called for the organizer notification' => $organizerCall !== false,
    'state is known before the organizer subject is rendered' => $organizerCall !== false && $subject !== false && $organizerCall < $subject,
    'state is known before the organizer body is rendered' => $organizerCall !== false && $customBody !== false && $organizerCall < $customBody,
    'state helper returns a notice and a change summary' => str_contains($listener, "'stateNotice' => \$stateNotice")
        && str_contains($listener, "'changes' => \$parts === [] ? '' :"),
    'one notice per flow that can notify the organizer' => substr_count($listener, '$stateNotice = $l10n->t(') === 7,
    'notice names the attendee as the cancelling party' => str_contains($listener, "\$hint === HintVar::APPT_CANCEL:")
        && str_contains($listener, "The attendee canceled the booking."),
    'notice names the automatic cancellation' => str_contains($listener, 'The booking was canceled automatically because it was not confirmed in time.'),
    'change summary reuses the shared change flags' => str_contains($listener, 'if ($hashChanges[0] === true)')
        && str_contains($listener, 'if ($hashChanges[1] === true)')
        && str_contains($listener, 'if ($hashChanges[2] === true'),
    'fallback body states what happened' => str_contains($listener, '$this->addRenderedBodyText($tmpl, [$orgVars[\'stateNotice\']]);'),
    'fallback body omits an empty change summary' => str_contains($listener, "if (\$orgVars['changes'] !== '') {"),
    'notice placeholder in the settings UI' => str_contains($ui, "{key: 'stateNotice'"),
    'change placeholder in the settings UI' => str_contains($ui, "{key: 'changes'"),
    'german catalog has the cancellation notice' => str_contains($de, '"Die buchende Person hat die Buchung abgesagt."'),
    'german catalog has the change summary label' => str_contains($de, '"Changed: %s" : "Geändert: %s"'),
    // A custom body replaces the default text, the date/time line and the
    // booking form details; only the debug lines stay unconditional.
    'organizer default content is gated on a custom body' => str_contains($listener, '$hasCustomBody = $this->customBody(')
        && str_contains($listener, 'if (!$hasCustomBody) {'),
    'date/time line only for the default body' => ($gate = strpos($listener, 'if (!$hasCustomBody) {')) !== false
        && ($dt = strpos($listener, '$utils->getDateTimeString($evt_dt, $utz_info, 0, $organizerL10n));')) !== false
        && ($page = strpos($listener, '// Add page name')) !== false
        && $gate < $dt && $dt < $page,
    'page name only for the default body' => ($gate = strpos($listener, 'if (!$hasCustomBody) {')) !== false
        && ($page = strpos($listener, '// Add page name')) !== false
        && ($debug = strpos($listener, 'debug_cncl: hint')) !== false
        && $gate < $page && $page < $debug,
    'debug lines stay outside the gate' => ($close = strpos($listener, 'if ($is_cancelled && $settings[BackendUtils::DEBUGGING_MODE]')) !== false
        && ($debug = strpos($listener, 'debug_cncl: hint')) !== false
        && $close < $debug,
    'plain list items drop the empty parenthesis' => str_contains($listener, "strip_tags(\$str), false];"),
];
foreach ($tests as $reason => $passed) {
    if (!$passed) {
        throw new RuntimeException('Wiring missing: ' . $reason);
    }
}
echo "Organizer notification state smoke tests passed\n";
