<?php

namespace App\Http\Middleware;

use App\Support\LeadSource;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers where a visitor came from for 30 days, in a first-party functional cookie
 * (encrypted by EncryptCookies, read only by this site, never sent to third parties).
 *
 * - ?s=<src> (or ?utm_source=<src>): the first tag seen is kept as "first" and never
 *   overwritten; every tag seen updates "last".
 * - The landing path and external referrer host are recorded on the visit that first
 *   sets the cookie, including untagged visits from another site (e.g. google.com).
 */
class TrackLeadSource
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            $this->track($request);
        }

        return $next($request);
    }

    private function track(Request $request): void
    {
        $source = LeadSource::fromQuery($request);
        $referrer = LeadSource::externalReferrerHost($request);
        $hasCookie = $request->cookie(LeadSource::COOKIE) !== null;

        if ($source === null && ($hasCookie || $referrer === null)) {
            return;
        }

        $data = LeadSource::read($request);

        if ($source !== null) {
            $data['first'] ??= $source;
            $data['last'] = $source;
        }

        if (! $hasCookie) {
            $data['landing'] = substr('/'.ltrim($request->path(), '/'), 0, 255);
            $data['ref'] = $referrer;
        }

        Cookie::queue(LeadSource::COOKIE, json_encode($data), LeadSource::MINUTES);
    }
}
