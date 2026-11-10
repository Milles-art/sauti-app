<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrendingTag;
use Illuminate\Http\JsonResponse;

class TrendingController extends Controller
{
    /**
     * List trending topics in their seeded order.
     */
    public function index(): JsonResponse
    {
        return response()->json(TrendingTag::all());
    }
}
