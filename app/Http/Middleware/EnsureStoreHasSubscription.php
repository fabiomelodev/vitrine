<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\StoreTeam;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Teste vencido ou assinatura sem pagamento: o(a) dono(a) só acessa a página "Assinatura";
 * a equipe vê um aviso para falar com o(a) dono(a).
 */
class EnsureStoreHasSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $store = Filament::getTenant();

        if (! $store instanceof Store || $request->user()?->is_super_admin || $store->hasActiveAccess()) {
            return $next($request);
        }

        $routeName = (string) $request->route()?->getName();

        // A equipe não acessa a assinatura: mostra o aviso em vez de redirecionar.
        if (! StoreTeam::isOwner($request->user(), $store)) {
            if (str_contains($routeName, '.auth.')) {
                return $next($request);
            }

            abort(403, 'A vitrine da '.$store->name.' está com a assinatura pendente. Avise o(a) dono(a) da loja para regularizar.');
        }

        if (str_contains($routeName, 'assinatura') || str_contains($routeName, 'tenant.profile') || str_contains($routeName, '.auth.')) {
            return $next($request);
        }

        return redirect()->to(url('painel/'.$store->slug.'/assinatura'));
    }
}
