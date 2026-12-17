<?php

namespace App\Http\Middleware;

use App\Support\SiteAcquisition;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Conta a visita ao site da plataforma e guarda a origem para o cadastro.
 */
class TrackSiteVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        SiteAcquisition::handle($request);

        return $next($request);
    }
}
