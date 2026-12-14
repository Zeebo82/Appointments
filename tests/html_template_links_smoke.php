<?php
require __DIR__ . '/../lib/Backend/HtmlTemplate.php';
use OCA\Appointments\Backend\HtmlTemplate;

function assertKept(string $haystack, string $needle, string $message): void
{
    if (!str_contains($haystack, $needle)) {
        throw new \RuntimeException($message . ' :: ' . $haystack);
    }
}

function assertDropped(string $haystack, string $needle, string $message): void
{
    if (str_contains($haystack, $needle)) {
        throw new \RuntimeException($message . ' :: ' . $haystack);
    }
}

// A new-tab link survives on booking pages, and gains the privacy attributes.
foreach ([false, true] as $emailContext) {
    $ctx = $emailContext ? 'email' : 'booking page';
    $safe = HtmlTemplate::sanitize('<a href="https://example.org/info" target="_blank">Info</a>', $emailContext);
    assertKept($safe, 'target="_blank"', "target dropped in $ctx");
    assertKept($safe, 'rel="noopener noreferrer"', "rel missing in $ctx");
    assertKept($safe, 'href="https://example.org/info"', "href dropped in $ctx");
}

// A rel supplied by the author never survives, whatever the attribute order,
// and never duplicates the enforced one.
foreach ([
    '<a href="https://example.org" target="_blank" rel="opener">x</a>',
    '<a href="https://example.org" rel="opener" target="_blank">x</a>',
    '<a href="https://example.org" target="_blank" rel="noopener">x</a>',
    '<a href="https://example.org" rel="noopener noreferrer" target="_blank">x</a>',
] as $raw) {
    $safe = HtmlTemplate::sanitize($raw);
    assertDropped($safe, 'rel="opener"', 'author rel survived');
    assertKept($safe, 'rel="noopener noreferrer"', 'enforced rel missing: ' . $raw);
    if (substr_count($safe, 'rel=') !== 1) {
        throw new \RuntimeException('rel written more than once: ' . $safe);
    }
}

// Only the _blank marker is allowed; every other target is dropped, and no
// rel is added without it.
foreach (['_self', '_top', '_parent', 'blank', '_BLANK', 'blank_'] as $target) {
    $safe = HtmlTemplate::sanitize('<a href="https://example.org" target="' . $target . '">x</a>');
    assertDropped($safe, 'target=', 'non-_blank target kept: ' . $target);
    assertDropped($safe, 'rel=', 'rel added without _blank: ' . $target);
}

// Surrounding whitespace must not slip a new-tab link past the rel check: the
// marker is normalised, so the anchor keeps both attributes.
foreach ([' _blank', '_blank ', '  _blank  '] as $target) {
    $safe = HtmlTemplate::sanitize('<a href="https://example.org" target="' . $target . '">x</a>');
    assertKept($safe, 'target="_blank"', 'padded target not normalised: ' . $safe);
    assertKept($safe, 'rel="noopener noreferrer"', 'rel missing for padded target');
}

// The new-tab allowance must not become a way to keep an unsafe scheme: an
// unparseable href is still removed, leaving a link without a destination.
$safe = HtmlTemplate::sanitize('<a href="javascript:alert(1)" target="_blank">x</a>');
assertDropped($safe, 'javascript:', 'unsafe href kept');
assertKept($safe, 'rel="noopener noreferrer"', 'rel missing on href-less anchor');

// Relative and local destinations still pass through with the marker.
$safe = HtmlTemplate::sanitize('<a href="/codierung" target="_blank">x</a><a href="mailto:a@example.org" target="_blank">m</a>');
assertKept($safe, 'href="/codierung"', 'local href dropped');
assertKept($safe, 'href="mailto:a@example.org"', 'mailto href dropped');

// rel must not leak onto images or onto anchors without the marker.
assertDropped(HtmlTemplate::sanitize('<img src="https://img.example.org/a.png" rel="noopener">'), 'rel=', 'rel leaked to img');
assertDropped(HtmlTemplate::sanitize('<a href="https://example.org">x</a>'), 'rel=', 'rel on plain link');
assertKept(
    HtmlTemplate::sanitize('<img src="https://img.example.org/a.png">'),
    'referrerpolicy="no-referrer"',
    'image referrer policy lost'
);

// Sanitizing twice must not change the result.
$once = HtmlTemplate::sanitize('<a href="https://example.org" target="_blank">x</a>');
if ($once !== HtmlTemplate::sanitize($once)) {
    throw new \RuntimeException('sanitize not idempotent: ' . $once);
}

echo "HTML link smoke tests passed\n";
