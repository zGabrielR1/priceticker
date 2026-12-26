<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class GuideController extends Controller
{
    public function index(): View
    {
        return view('site.guides', ['guides' => config('guides')]);
    }

    public function show(string $guide): View
    {
        abort_unless(is_array(config('guides.'.$guide)), 404);

        return view('site.guide', ['guide' => config('guides.'.$guide)]);
    }
}
