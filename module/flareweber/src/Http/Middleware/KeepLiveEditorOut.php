<?php

namespace FlareWeber\Http\Middleware;

use Closure;
use FlareWeber\Builder\PageStore;
use Illuminate\Http\Request;

/**
 * Microweber puts its own editor into every page an administrator opens in a
 * frame, and remembers that for the session. Pages in the builder's theme are
 * edited in FlareWeber, whose preview shows them in a frame as visitors get them.
 */
class KeepLiveEditorOut
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethod('GET') && !$request->is('flareweber/*', 'admin*', 'api/*') && PageStore::active()) {
            $request->headers->remove('Sec-Fetch-Dest');
            if ($request->hasSession()) {
                $request->session()->forget(['editmode', 'editmode_iframe', 'back_to_editmode']);
            }
        }

        return $next($request);
    }
}
