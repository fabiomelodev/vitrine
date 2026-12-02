<?php

namespace App\Http\Controllers;

use App\Support\Platform;
use Illuminate\Http\JsonResponse;

/**
 * Manifesto do painel do lojista: permite "Adicionar à tela de início" no celular.
 * No iPhone, o push só funciona com o painel adicionado à tela de início.
 */
class PanelManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $logo = Platform::logoUrl();
        $type = match (strtolower(pathinfo((string) Platform::logoPath(), PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return response()->json([
            'name' => Platform::name().' · Painel',
            'short_name' => Platform::name(),
            'start_url' => '/painel',
            'scope' => '/painel',
            'display' => 'standalone',
            'background_color' => '#F5F3EF',
            'theme_color' => '#1C1A17',
            'lang' => 'pt-BR',
            'icons' => $logo ? [['src' => $logo, 'sizes' => 'any', 'type' => $type, 'purpose' => 'any']] : [],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
