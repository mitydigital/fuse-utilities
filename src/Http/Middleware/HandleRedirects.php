<?php

namespace MityDigital\FuseUtilities\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use MityDigital\FuseUtilities\Support\RedirectHits;
use MityDigital\FuseUtilities\Support\Redirects;
use Statamic\Facades\Site;
use Symfony\Component\HttpFoundation\Response;

/**
 * Follows a redirect only when the request would otherwise be a 404, so real pages always win
 * and normal page views do no extra work.
 */
class HandleRedirects
{
    public function __construct(protected Redirects $redirects, protected RedirectHits $hits) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 404
            || ! in_array($request->method(), ['GET', 'HEAD'], true)
            || ! $this->redirects->isInstalled()) {
            return $response;
        }

        $site = Site::findByUrl($request->url()) ?? Site::default();
        $path = $this->redirects->normalisePath($site->relativePath($request->url()));

        if (! $redirect = $this->redirects->find($path, $site->handle())) {
            return $response;
        }

        $url = $this->redirects->destinationUrl($redirect);

        if (! $url || rtrim($url, '/') === rtrim($request->url(), '/')) {
            return $response;
        }

        if (($query = $request->getQueryString()) && ! str_contains($url, '?')) {
            $url .= '?'.$query;
        }

        $this->hits->recordLater($redirect->id());

        return redirect()->away($url, $this->redirects->status($redirect));
    }
}
