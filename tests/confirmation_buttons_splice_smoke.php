<?php
// Smoke test: the native button group is spliced into the
// {{confirmationButtons}} position inside one sanitized document, so
// table-based custom bodies keep their layout, the buttons always render,
// and plain-text clients still get the action URLs.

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
            public function addBodyButtonGroup(string $textLeft, string $urlLeft, string $textRight, string $urlRight, string $plainTextLeft = '', string $plainTextRight = ''): void;
        }
    }
}

namespace {
    use OCA\Appointments\Backend\DavListener;
    use OCA\Appointments\Backend\HtmlTemplate;

    require __DIR__ . '/../lib/Backend/HtmlTemplate.php';
    require __DIR__ . '/../lib/Backend/BackendUtils.php';
    require __DIR__ . '/../lib/Backend/DavListener.php';

    class CaptureTemplate implements \OCP\Mail\IEMailTemplate
    {
        public array $bodyTexts = [];
        public array $buttonGroups = [];

        public function setSubject(string $subject): void
        {
        }

        public function addBodyText(string $text, $plainText = ''): void
        {
            $this->bodyTexts[] = [$text, $plainText];
        }

        public function addBodyButtonGroup(string $textLeft, string $urlLeft, string $textRight, string $urlRight, string $plainTextLeft = '', string $plainTextRight = ''): void
        {
            $this->buttonGroups[] = [$textLeft, $urlLeft, $textRight, $urlRight];
        }
    }

    function must(bool $cond, string $what): void
    {
        if (!$cond) {
            throw new RuntimeException('FAILED: ' . $what);
        }
    }

    function runCustomBody(string $raw, array $vars, ?array $buttons): array
    {
        $listener = (new ReflectionClass(DavListener::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(DavListener::class, 'customBody');
        $method->setAccessible(true);
        $template = new CaptureTemplate();
        $inserted = false;
        $ok = $method->invokeArgs($listener, [$template, ['body' => $raw], 'body', $vars, $buttons, &$inserted]);
        // Custom fragments are queued by DavListener and must be flushed
        // onto the template before its body can be inspected.
        $flush = new ReflectionMethod(DavListener::class, 'flushCustomBodyFragments');
        $flush->setAccessible(true);
        $flush->invokeArgs($listener, [$template]);
        return [$ok, $inserted, $template];
    }

    $buttons = ['Confirm', 'https://example.org/booking/confirm/abc123', 'Cancel', 'https://example.org/booking/cancel/abc123'];
    $vars = [
        'salutation' => 'Dear Max Mustermann,',
        'date' => '15.10.2025',
        'time' => '10:30',
        'organization' => 'ADFC Duisburg e. V.',
        'location' => 'Mülheimer Str. 91, 47058 Duisburg',
    ];

    // --- 1. Table template: buttons must stay inside the marker's table ---
    $raw = file_get_contents(__DIR__ . '/../mail-test/request-body.html');
    [$ok, $inserted, $template] = runCustomBody($raw, $vars, $buttons);
    must($ok && $inserted, 'customBody handled the marker');
    must($template->buttonGroups === [], 'no fallback button group for the table template');
    must(count($template->bodyTexts) === 1, 'the whole body is one fragment');
    [$html, $plain] = $template->bodyTexts[0];
    if (getenv('APPT_SMOKE_DUMP') !== false) {
        echo $html, PHP_EOL, PHP_EOL, '--- PLAIN ---', PHP_EOL, $plain, PHP_EOL;
    }

    must(str_contains($html, 'confirm/abc123') && str_contains($html, 'cancel/abc123'), 'button URLs present');
    must(!str_contains($html, 'APPTBTN') && !str_contains($plain, 'APPTBTN'), 'no token leak');
    must(substr_count($html, 'class="nc-button"') === 2, 'two inline button anchors');
    must(!str_contains($html, 'width:550px') && !str_contains($html, 'min-width:490px'), 'no fixed widths that break cell flow');
    must(str_contains($html, 'background:#0082c9') && str_contains($html, 'color:#fefefe'), 'theming primary with forced white text');
    must(str_contains($html, 'href="https://example.org/booking/confirm/abc123"')
        && str_contains($html, 'href="https://example.org/booking/cancel/abc123"'), 'button links escaped in place');
    // Content order preserved: salutation, buttons, link rows.
    $pSalutation = strpos($html, 'Dear Max Mustermann');
    $pConfirm = strpos($html, 'confirm/abc123');
    $pLinks = strpos($html, 'Alles Wichtige');
    must($pSalutation !== false && $pConfirm !== false && $pLinks !== false, 'all body parts present');
    must($pSalutation < $pConfirm && $pConfirm < $pLinks, 'buttons sit between salutation and the link rows');
    // The marker splice does not introduce a core row boundary: the custom
    // body's own nested tables may close between the buttons and the
    // content after them, core's must not.
    must(!str_contains(substr($html, $pConfirm, $pLinks - $pConfirm), 'row description'),
        'the marker and the link rows share the custom body block');
    must(str_contains($html, '<ul'), 'list markup kept');
    // Plain text: action URLs in button position.
    must(str_contains($plain, 'Dear Max Mustermann'), 'plain salutation');
    must(str_contains($plain, 'Confirm: https://example.org/booking/confirm/abc123'), 'plain confirm line');
    must(str_contains($plain, 'Cancel: https://example.org/booking/cancel/abc123'), 'plain cancel line');
    $plainConfirm = strpos($plain, 'Confirm: ');
    $plainLinks = strpos($plain, 'Alles Wichtige');
    must($plainConfirm !== false && $plainLinks !== false && $plainConfirm < $plainLinks, 'plain text keeps button position');
    must(!str_contains($plain, 'style='), 'plain text has no markup');

    // --- 2-4. Pathological markers: fallback keeps the styled actions ---
    $fallbackCases = [
        'comment marker' => '<p>Hi</p><!-- {{confirmationButtons}} --><p>Bye</p>',
        'attribute marker' => '<p title="{{confirmationButtons}}">Hello</p>',
        'dropped-element marker' => '<p>Hi</p><form>{{confirmationButtons}}</form><p>Bye</p>',
    ];
    foreach ($fallbackCases as $what => $rawCase) {
        [$ok, $inserted, $template] = runCustomBody($rawCase, $vars, $buttons);
        $allHtml = implode('', array_merge(
            array_column($template->bodyTexts, 0),
            array_column($template->bodyTexts, 1)
        ));
        must($ok && $inserted, "$what: customBody handled");
        must($template->buttonGroups === [], "$what: no core button group call");
        must(str_contains($allHtml, 'class="nc-button"') && str_contains($allHtml, 'confirm/abc123'),
            "$what: styled buttons kept");
        must(!str_contains($allHtml, 'APPTBTN'), "$what: no token leak");
    }

    // --- 5. Marker mid-paragraph: buttons flow inline in the text ---
    [$ok, $inserted, $template] = runCustomBody('<p>Hello {{confirmationButtons}} bye</p>', $vars, $buttons);
    must($ok && $inserted, 'mid-paragraph marker handled');
    [$html, $plain] = $template->bodyTexts[0];
    $pHello = strpos($html, 'Hello');
    $pConfirm = strpos($html, 'confirm/abc123');
    $pBye = strpos($html, 'bye');
    must($pHello !== false && $pConfirm !== false && $pBye !== false, 'mid-paragraph parts present');
    must($pHello < $pConfirm && $pConfirm < $pBye, 'buttons render inline between the surrounding words');

    // --- 6. Marker in a narrow cell: no fixed-width overflow ---
    [$ok, $inserted, $template] = runCustomBody('<table style="width:200px"><tr><td>{{confirmationButtons}}</td></tr></table>', $vars, $buttons);
    must($ok && $inserted, 'narrow-cell marker handled');
    [$html, $plain] = $template->bodyTexts[0];
    must(!str_contains($html, 'width:550px') && !str_contains($html, 'min-width:490px'), 'narrow cell has no fixed-width markup');
    must(strpos($html, 'confirm/abc123') < strpos($html, '</table>'), 'buttons inside the narrow cell');

    // --- 7. No marker: no buttons inserted by customBody (the caller adds them) ---
    [$ok, $inserted, $template] = runCustomBody('<p>Just text</p>', $vars, $buttons);
    must($ok && !$inserted && $template->buttonGroups === [], 'no marker means no insertion');

    // --- 8. Attendee data cannot collide with the random token ---
    $varsCollision = $vars;
    $varsCollision['location'] = 'APPTCONFIRMATIONBUTTONSTOKEN';
    [$ok, $inserted, $template] = runCustomBody($raw, $varsCollision, $buttons);
    must($ok && $inserted, 'collision case handled');
    [$html, $plain] = $template->bodyTexts[0];
    must(substr_count($html, 'confirm/abc123') === 1, 'attendee data cannot duplicate buttons');
    must(str_contains($html, 'APPTCONFIRMATIONBUTTONSTOKEN'), 'attendee data survives as text');

    // --- 9. HtmlTemplate::renderWithButtonToken direct checks ---
    $split = HtmlTemplate::renderWithButtonToken('<table><tr><td>', '</td></tr></table>', [], 'TOK123');
    must($split !== null && str_starts_with($split[0], '<table') && str_contains($split[1], '</table>'), 'token survives as text');
    must(HtmlTemplate::renderWithButtonToken('<p title="', '">x</p>', [], 'TOK123') === null, 'attribute token rejected');
    must(HtmlTemplate::renderWithButtonToken('<form>', '</form>', [], 'TOK123') === null, 'dropped-element token rejected');

    // --- 10-12. {{cancelation}} marker splices the system cancel line ---
    function runCancelBody(string $raw, ?string $cancelUrl): array
    {
        $listener = (new ReflectionClass(DavListener::class))->newInstanceWithoutConstructor();
        $l10n = new class {
            public function t(string $pattern, array $args = [])
            {
                return vsprintf($pattern, $args);
            }
        };
        $prop = new ReflectionProperty(DavListener::class, 'l10N');
        $prop->setAccessible(true);
        $prop->setValue($listener, $l10n);
        $method = new ReflectionMethod(DavListener::class, 'customBody');
        $method->setAccessible(true);
        $template = new CaptureTemplate();
        $cancelInserted = false;
        $unused = null;
        $provider = $cancelUrl === null
            ? null
            : function () use ($cancelUrl): string {
                return $cancelUrl;
            };
        $args = [$template, ['body' => $raw], 'body', [], null, &$unused, $provider, &$cancelInserted];
        $ok = $method->invokeArgs($listener, $args);
        $flush = new ReflectionMethod(DavListener::class, 'flushCustomBodyFragments');
        $flush->setAccessible(true);
        $flush->invokeArgs($listener, [$template]);
        return [$ok, $cancelInserted, $template];
    }

    $cancelUrl = 'https://example.org/booking/cncf?d=xyz123';

    // 10. Marker in its own cell: the cancel line renders exactly there.
    [$ok, $inserted, $template] = runCancelBody(
        '<table><tr><td>Hi</td></tr><tr><td>{{cancelation}}</td></tr></table>', $cancelUrl);
    must($ok && $inserted, 'cancel body: customBody handled the marker');
    [$html, $plain] = $template->bodyTexts[0];
    must(substr_count($html, 'cncf?d=xyz123') === 1, 'cancel body: single system cancel link');
    must(str_contains($html, 'class="nc-button"') && str_contains($html, '#ffffff'),
        'cancel body: cancel button styling present');
    $pHi = strpos($html, 'Hi');
    $pCancel = strpos($html, 'cncf?d=xyz123');
    $pEnd = strpos($html, '</table>');
    must($pHi !== false && $pCancel > $pHi && $pCancel < $pEnd, 'cancel body: line inside the marker cell');
    must(str_contains($plain, 'To cancel your appointment please visit: https://example.org/booking/cncf?d=xyz123'),
        'cancel body: plain text carries the URL');
    must(!str_contains($html . $plain, 'APPTCNL') && !str_contains($html . $plain, '{{cancelation}}'),
        'cancel body: no token or marker leak');

    // 11. Marker without a URL: token consumed, nothing rendered.
    [$ok, $inserted, $template] = runCancelBody('<table><tr><td>{{cancelation}}</td></tr></table>', null);
    must($ok && $inserted, 'cancel body without URL: token consumed');
    $allHtml = implode('', array_column($template->bodyTexts, 0));
    must(!str_contains($allHtml, 'Cancel Appointment') && !str_contains($allHtml, '{{cancelation}}'),
        'cancel body without URL: nothing rendered');

    // 12. Marker inside an attribute: not spliced, the caller still appends.
    [$ok, $inserted, $template] = runCancelBody('<p title="{{cancelation}}">x</p>', $cancelUrl);
    must($ok && !$inserted, 'cancel attribute marker: no splice');
    $allHtml = implode('', array_merge(
        array_column($template->bodyTexts, 0),
        array_column($template->bodyTexts, 1)
    ));
    must(!str_contains($allHtml, 'Cancel Appointment'), 'cancel attribute marker: cell content clean');
    must(!str_contains($allHtml, 'APPTCNL'), 'cancel attribute marker: no token leak');

    echo "Confirmation button splice smoke tests passed\n";
}
