<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Where a lead came from. Marketing links carry a short tag (https://aibrainl.ink/?s=gbp);
 * TrackLeadSource remembers it in a first-party cookie for 30 days and the contact form
 * stores it on the lead.
 */
class LeadSource
{
    public const COOKIE = 'lead_src';

    public const MINUTES = 60 * 24 * 30;

    /** Lowercase, keep only [a-z0-9_-], max 40 characters; null when nothing is left. */
    public static function sanitize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = substr(preg_replace('/[^a-z0-9_-]/', '', strtolower($value)), 0, 40);

        return $clean === '' ? null : $clean;
    }

    /** The source tag on this request: ?s= first, then ?utm_source=. */
    public static function fromQuery(Request $request): ?string
    {
        return self::sanitize($request->query('s')) ?? self::sanitize($request->query('utm_source'));
    }

    /** The host of an external referrer, or null for none / our own site. */
    public static function externalReferrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = strtolower($host);
        if ($host === strtolower($request->getHost()) || ! preg_match('/^[a-z0-9.-]+$/', $host)) {
            return null;
        }

        return substr($host, 0, 255);
    }

    /**
     * What the cookie holds, always with the four keys.
     *
     * @return array{first: ?string, last: ?string, landing: ?string, ref: ?string}
     */
    public static function read(Request $request): array
    {
        $data = json_decode((string) $request->cookie(self::COOKIE), true);
        $data = is_array($data) ? $data : [];

        return [
            'first' => self::sanitize($data['first'] ?? null),
            'last' => self::sanitize($data['last'] ?? null),
            'landing' => is_string($data['landing'] ?? null) ? substr($data['landing'], 0, 255) : null,
            'ref' => is_string($data['ref'] ?? null) ? substr($data['ref'], 0, 255) : null,
        ];
    }

    /**
     * The contact columns for this request's visitor.
     *
     * @return array{source_first: ?string, source_last: ?string, landing_path: ?string, referrer_host: ?string}
     */
    public static function forContact(Request $request): array
    {
        $data = self::read($request);

        return [
            'source_first' => $data['first'],
            'source_last' => $data['last'],
            'landing_path' => $data['landing'],
            'referrer_host' => $data['ref'],
        ];
    }
}
