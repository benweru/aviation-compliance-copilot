<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Inspectors land on the review queue, applicants on their own applications. */
    public function __invoke(Request $request): RedirectResponse
    {
        return $request->user()->isInspector()
            ? redirect()->route('queue.index')
            : redirect()->route('applications.index');
    }
}
