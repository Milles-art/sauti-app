<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    /**
     * List every explore category.
     */
    public function index(): JsonResponse
    {
        return response()->json(Category::orderBy('name')->get());
    }
}
