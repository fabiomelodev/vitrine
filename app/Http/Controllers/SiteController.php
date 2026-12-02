<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\Plan;
use App\Models\Testimonial;
use App\Support\Platform;

/**
 * Site institucional: página inicial, termos e privacidade.
 */
class SiteController extends Controller
{
    public function home()
    {
        return view('site.home', [
            'plan' => Plan::default(),
            'demoUrl' => Platform::demoStoreUrl(),
            'testimonials' => Testimonial::query()->forHome()->get(),
            'faqs' => Faq::query()->forHome()->get(),
        ]);
    }

    public function terms()
    {
        return view('site.terms');
    }

    public function privacy()
    {
        return view('site.privacy');
    }
}
