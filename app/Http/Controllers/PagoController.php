<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\User;
use Illuminate\Http\Request;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\MercadoPagoConfig;

class PagoController extends Controller
{
    public function __construct()
    {
        MercadoPagoConfig::setAccessToken(config('mercadopago.access_token'));
    }

    /**
     * 1. CREAR PREFERENCIA DE PAGO
     * POST /api/cursos/{id}/checkout
     */
    public function crearPreferencia(Request $request, $cursoId)
    {
        $user = $request->user();
        $curso = Curso::findOrFail($cursoId);

        $frontendUrl = config('app.frontend_url', env('FRONTEND_URL', 'https://ehl-frontend.vercel.app'));

        $client = new PreferenceClient();

        try {
            $preference = $client->create([
                "items" => [
                    [
                        "id" => (string) $curso->id,
                        "title" => $curso->titulo,
                        "quantity" => 1,
                        "unit_price" => (float) $curso->preciopromo,
                        "currency_id" => "ARS",
                    ]
                ],
                "back_urls" => [
                    "success" => "{$frontendUrl}/cursos/{$cursoId}",
                    "failure" => "{$frontendUrl}/cursos/{$cursoId}",
                    "pending" => "{$frontendUrl}/cursos/{$cursoId}",
                ],
                "auto_return" => "approved",
                "external_reference" => "{$user->id}_{$curso->id}",
            ]);

            return response()->json([
                'init_point' => $preference->init_point,
                'preference_id' => $preference->id,
            ]);
        } catch (MPApiException $e) {
            return response()->json([
                'message' => 'Error al crear preferencia',
                'error' => $e->getApiResponse()->getContent(),
            ], 500);
        }
    }

    /**
     * 2. WEBHOOK
     * POST /api/webhook/mercadopago
     */
    public function webhook(Request $request)
    {
        $data = $request->all();

        if (($data['type'] ?? null) === 'payment') {
            $externalReference = $data['external_reference'] ?? '';
            $parts = explode('_', $externalReference);

            if (count($parts) === 2) {
                $userId = $parts[0];
                $cursoId = $parts[1];

                $user = User::find($userId);

                if ($user && !$user->cursos()->where('curso_id', $cursoId)->exists()) {
                    $user->cursos()->attach($cursoId);
                }
            }
        }

        return response()->json(['status' => 'ok'], 200);
    }
}