<?php

namespace App\Http\Controllers;

use App\Services\TableauDeBord;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TableauDeBordController extends Controller
{
    public function index(Request $request, TableauDeBord $tableauDeBord): JsonResponse
    {
        return response()->json($tableauDeBord->pour($request->user()));
    }
}