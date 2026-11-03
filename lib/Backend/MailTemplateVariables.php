<?php

namespace OCA\Appointments\Backend;

/**
 * Available placeholders for custom booking, confirmation, cancellation,
 * update, reminder and organizer email HTML bodies and subjects.
 *
 * This class only prepares text values. HtmlTemplate escapes substitutions
 * and sanitizes HTML when rendering the message.
 */
final class MailTemplateVariables
{
    public static function build(
        string $name,
        string $organization,
        string $dateTime,
        string $attendeeEmail,
        string $organizationEmail,
        string $organizationPhone,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        string $timeZone,
        $l10n,
        string $location = '',
        string $attendeePhone = '',
        bool $attendeeNameMissing = false
    ): array {
        // The booking form contains a single free-text name field. Do not try
        // to guess first names or family names from its contents.

        [$date, $time, $endTime] = self::formatParts($start, $end, $timeZone, $l10n);

        // An explicit booking flag is more accurate than treating the word
        // "Guest" as necessarily anonymous (it might be someone's name).
        $displayName = $attendeeNameMissing ? '' : $name;
        $salutation = $attendeeNameMissing
            ? $l10n->t('Hello,')
            : $l10n->t('Dear %s,', [$displayName]);

        return [
            'name' => $displayName,
            'salutation' => $salutation,
            'attendeeEmail' => $attendeeEmail,
            'attendeePhone' => $attendeePhone,
            'dateTime' => $dateTime,
            'date' => $date,
            'time' => $time,
            'endTime' => $endTime,
            'durationMinutes' => (string)max(0, (int)round(
                ($end->getTimestamp() - $start->getTimestamp()) / 60
            )),
            'location' => $location,
            'organization' => $organization,
            'organizationEmail' => $organizationEmail,
            'organizationPhone' => $organizationPhone,
        ];
    }

    private static function formatParts(
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
        string $timeZone,
        $l10n
    ): array {
        // Floating iCalendar times have no TZID and must keep their wall time.
        $floating = str_starts_with($timeZone, 'F');
        if (!$floating) {
            $zoneName = str_starts_with($timeZone, 'T') ? substr($timeZone, 1) : $timeZone;
            try {
                $tz = new \DateTimeZone($zoneName);
            } catch (\Throwable $e) {
                // Keep the original event timezone if the supplied ID is invalid.
                $tz = null;
            }
        }

        // Nextcloud's L10N::l() only accepts mutable \DateTime and falls back
        // to timestamp 0 (1. Januar 1970) for \DateTimeImmutable values.
        $start = \DateTime::createFromInterface($start);
        $end = \DateTime::createFromInterface($end);
        if (!$floating && $tz !== null) {
            $start->setTimezone($tz);
            $end->setTimezone($tz);
        }

        return [
            $l10n->l('date', $start, ['width' => 'long']),
            $l10n->l('time', $start, ['width' => 'short']),
            $l10n->l('time', $end, ['width' => 'short'])
        ];
    }
}
