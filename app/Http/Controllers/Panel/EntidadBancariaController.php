<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Sireb\SirebException;
use App\Sireb\SirebService;
use Illuminate\Http\JsonResponse;

class EntidadBancariaController extends Controller
{
    public function __invoke(SirebService $sireb): JsonResponse
    {
        try {
            $lista = ['bancos' => $sireb->entidadesBancarias(), 'disponible' => true];
        } catch (SirebException) {
            $lista = ['bancos' => [], 'disponible' => false];
        }

        return response()->json($lista)->header('Cache-Control', 'private, no-store');
    }
}
