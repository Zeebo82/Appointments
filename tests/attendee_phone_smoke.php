<?php
// Smoke test: the attendee's phone is taken from the appointment description.
// The description is built as "name\n[phone\n]email[_more_data]" (see
// BackendUtils::dataAppt), so a single extra form field makes the second line
// the email address. That line must never be reported as a phone number: the
// address's dot and digits used to satisfy the old "looks like a phone"
// character test, so {{attendeePhone}} rendered "example@invalid.tld".

namespace OCP\EventDispatcher {
    if (!class_exists(Event::class, false)) {
        class Event {}
    }
    if (!interface_exists(IEventListener::class, false)) {
        interface IEventListener
        {
            public function handle(Event $event): void;
        }
    }
}

namespace OCP\Mail {
    if (!interface_exists(IEMailTemplate::class, false)) {
        interface IEMailTemplate
        {
            public function setSubject(string $subject): void;
            public function addBodyText(string $text, $plainText = ''): void;
        }
    }
}

namespace {
    use OCA\Appointments\Backend\DavListener;

    require __DIR__ . '/../lib/Backend/HtmlTemplate.php';
    require __DIR__ . '/../lib/Backend/BackendUtils.php';
    require __DIR__ . '/../lib/Backend/DavListener.php';

    function must(bool $cond, string $what): void
    {
        if (!$cond) {
            throw new RuntimeException('FAILED: ' . $what);
        }
    }

    $listener = (new ReflectionClass(DavListener::class))->newInstanceWithoutConstructor();
    $phone = new ReflectionMethod(DavListener::class, 'getPhoneFromDescription');
    $phone->setAccessible(true);
    $get = function (string $description) use ($phone, $listener): string {
        return $phone->invoke($listener, $description);
    };

    // No phone, no extra form fields: name + email only.
    must($get("Max Mustermann\nexample@invalid.tld") === '',
        'two-line description has no phone line');

    // No phone, but custom form fields ("\nLabel: value" appended to the email
    // line) — the reported case: the email landed in the phone placeholder.
    must($get("Max Mustermann\nexample@invalid.tld\nVerein: ADFC Duisburg") === '',
        'email line after the name is not a phone');
    must($get("Max Mustermann\nanna@example.test\nVerein: ADFC Duisburg") === '',
        'address without digits is not a phone');
    must($get("Max Mustermann\nexample@invalid.tld\nVerein: ADFC\nBemerkung: bitte 2 Stühle") === '',
        'address before several form lines is not a phone');

    // Same for the extra ICS text the organizer can append to the description.
    must($get("Max Mustermann\nexample@invalid.tld\nBitte 10 Minuten früher kommen") === '',
        'email line before appended ICS text is not a phone');

    // A real phone line is returned unchanged, with and without extra fields.
    must($get("Max Mustermann\n0170 1234567\nexample@invalid.tld") === '0170 1234567',
        'phone line is detected');
    must($get("Max Mustermann\n0170 1234567\nexample@invalid.tld\nVerein: ADFC") === '0170 1234567',
        'phone line is detected before form fields');
    must($get("Max Mustermann\n+49 (0)170/123-456\nexample@invalid.tld\nVerein: ADFC") === '+49 (0)170/123-456',
        'phone formatting is preserved');

    // A name-only description (no email yet) carries no phone.
    must($get('Max Mustermann') === '', 'single-line description has no phone');

    // The reminder and cancellation emails, the organizer notification and both
    // extension hooks (attendeeTel) read the phone through this helper;
    // dropping one of those calls would silently show an empty phone there.
    $src = file_get_contents(__DIR__ . '/../lib/Backend/DavListener.php');
    must(substr_count($src, '$this->getPhoneFromDescription(') === 5,
        'every phone consumer uses the shared parser');

    echo "Attendee phone parsing smoke tests passed\n";
}
