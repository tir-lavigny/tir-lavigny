<?php

namespace App\Traits;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

trait RedirectsToPreviousList
{
    /**
     * Redirect to the given list route, keeping the page, search and filters
     * of the previous URL when the user comes from that same list.
     */
    protected function redirectToPreviousList(string $route, mixed $parameters = []): RedirectResponse
    {
        $listUrl = route($route, $parameters);
        $previousUrl = url()->previous();

        return redirect()->to(Str::before($previousUrl, '?') === $listUrl ? $previousUrl : $listUrl);
    }
}
