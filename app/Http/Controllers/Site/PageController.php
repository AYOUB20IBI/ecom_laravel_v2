<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class PageController extends Controller
{
    public function show(string $slug): View|RedirectResponse
    {
        $page = Page::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();

        // The home page lives at « / » only (one address for Google).
        if ($page->isHome()) {
            return redirect()->route('home', status: 301);
        }

        return view('site.page', ['page' => $page]);
    }
}
